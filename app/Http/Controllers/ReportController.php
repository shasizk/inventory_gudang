<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Category;
use App\Models\DoorLog;
use App\Models\IncomingItem;
use App\Models\OutgoingItem;
use App\Support\ExcelWorkbookExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Barryvdh\DomPDF\Facade\Pdf;

class ReportController extends Controller
{
    private const SECTIONS = ['mutasi', 'stok', 'peminjaman', 'absensi', 'akses'];

    public function index(Request $request)
    {
        $this->authorizeReport();
        $filters = $this->validatedFilters($request);
        $data = $this->reportData($filters);

        return view('pages.laporan.index', $data);
    }

    public function export(Request $request)
    {
        $this->authorizeReport();
        $filters = $this->validatedFilters($request, true);
        $data = $this->reportData($filters);
        $sections = array_values(array_intersect(
            $filters['sections'] ?? self::SECTIONS,
            self::SECTIONS
        ));

        if ($sections === []) {
            throw ValidationException::withMessages([
                'sections' => 'Pilih setidaknya satu bagian laporan untuk diunduh.',
            ]);
        }

        if ($filters['format'] === 'pdf') {
            $pdf = Pdf::loadView('pages.laporan.export-pdf', [
                ...$data,
                'sections' => $sections,
                'period' => $data['dashboard']['period'],
            ])->setPaper(
                $filters['paper'] ?? 'a4',
                $filters['orientation'] ?? 'landscape'
            );

            return $pdf->download('laporan-gudang-' . now()->format('Ymd-His') . '.pdf');
        }

        return $this->downloadExcel(
            $data['report'],
            $sections,
            $data['dashboard']['period']
        );
    }

    private function validatedFilters(Request $request, bool $forExport = false): array
    {
        $rules = [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'type' => ['nullable', 'in:barang,pintu'],
        ];

        if ($forExport) {
            $rules += [
                'format' => ['required', 'in:pdf,xlsx'],
                'sections' => ['nullable', 'array'],
                'sections.*' => ['string', 'in:' . implode(',', self::SECTIONS)],
                'orientation' => ['nullable', 'in:portrait,landscape'],
                'paper' => ['nullable', 'in:a4,letter,legal'],
                'signature' => ['nullable', 'boolean'],
            ];
        }

        $filters = $request->validate($rules);
        $filters['from'] = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $filters['to'] = $filters['to'] ?? now()->toDateString();
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();

        if ($to->toDateString() > now()->toDateString()) {
            throw ValidationException::withMessages([
                'to' => 'Tanggal akhir tidak boleh melewati hari ini.',
            ]);
        }

        if ($from->diffInDays($to) > 370) {
            throw ValidationException::withMessages([
                'to' => 'Rentang laporan maksimal 1 tahun agar grafik dan file tetap ringan.',
            ]);
        }

        $filters['category'] = isset($filters['category']) ? (int) $filters['category'] : null;

        return $filters;
    }

    private function reportData(array $filters): array
    {
        $from = Carbon::parse($filters['from'])->startOfDay();
        $to = Carbon::parse($filters['to'])->endOfDay();
        $categoryId = $filters['category'];

        $incoming = IncomingItem::query()
            ->with(['serialNumber', 'category'])
            ->whereBetween('received_at', [$from, $to])
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->orderByDesc('received_at')
            ->get();

        $outgoing = OutgoingItem::query()
            ->with('serialNumber.category')
            ->whereBetween('created_at', [$from, $to])
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->orderByDesc('created_at')
            ->get();

        $borrowings = Borrowing::query()
            ->with(['items.serialNumber.category'])
            ->withCount(['items as filtered_items_count' => fn ($items) => $items
                ->when($categoryId, fn ($query) => $query->whereHas(
                    'serialNumber',
                    fn ($serials) => $serials->where('category_id', $categoryId)
                ))])
            ->whereBetween('created_at', [$from, $to])
            ->when($categoryId, fn ($query) => $query->whereHas(
                'items.serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->orderByDesc('created_at')
            ->get();

        $attendance = Attendance::query()
            ->with('user')
            ->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()])
            ->orderByDesc('attendance_date')
            ->get();

        $doorLogs = DoorLog::query()
            ->whereBetween('at', [$from, $to])
            ->orderByDesc('at')
            ->get();

        $incomingByCategory = $incoming->groupBy('category_id');
        $outgoingByCategory = $outgoing->groupBy(
            fn (OutgoingItem $row) => $row->serialNumber?->category_id
        );
        $borrowedNow = BorrowingItem::query()
            ->with('serialNumber.category')
            ->whereNull('returned_at')
            ->whereHas('borrowing', fn ($query) => $query->whereNull('returned_at'))
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->get()
            ->groupBy(fn (BorrowingItem $row) => $row->serialNumber?->category_id);

        $categories = Category::query()
            ->when($categoryId, fn ($query) => $query->whereKey($categoryId))
            ->orderBy('name')
            ->get()
            ->map(function (Category $category) use (
                $incomingByCategory,
                $outgoingByCategory,
                $borrowedNow
            ) {
                $categoryIncoming = $incomingByCategory->get($category->id, collect());
                $categoryOutgoing = $outgoingByCategory->get($category->id, collect());
                $activeLoans = $borrowedNow->get($category->id, collect())->count();
                $totalIncoming = (int) $categoryIncoming->sum('qty');
                $totalOutgoing = $categoryOutgoing->count();
                $popularItem = $categoryOutgoing
                    ->map(fn (OutgoingItem $row) => $row->serialNumber?->item_name)
                    ->filter()
                    ->countBy()
                    ->sortDesc()
                    ->keys()
                    ->first();

                return [
                    'name' => $category->name,
                    'incoming' => $totalIncoming,
                    'outgoing' => $totalOutgoing,
                    'difference' => $totalIncoming - $totalOutgoing,
                    'borrowed' => $activeLoans,
                    'stock' => max(0, (int) IncomingItem::where('category_id', $category->id)->sum('qty')
                        - OutgoingItem::whereHas('serialNumber', fn ($query) => $query->where('category_id', $category->id))->count()
                        - $activeLoans),
                    'popular' => $popularItem ?: '-',
                ];
            })
            ->values();

        $loanMutations = $borrowings->flatMap(fn (Borrowing $borrowing) => $borrowing->items
            ->filter(fn (BorrowingItem $item) => ! $categoryId || $item->serialNumber?->category_id === $categoryId)
            ->map(fn (BorrowingItem $item) => [
                'date' => $item->created_at?->format('Y-m-d H:i'),
                'type' => 'Barang dipinjam',
                'item' => $item->serialNumber?->item_name ?? '-',
                'serial' => $item->serialNumber?->serial ?? '-',
                'category' => $item->serialNumber?->category?->name ?? '-',
                'qty' => 1,
                'actor' => $borrowing->borrower_name ?: '-',
                '_timestamp' => $item->created_at ?? $borrowing->created_at,
            ]));

        $returnedItems = BorrowingItem::query()
            ->with(['borrowing', 'serialNumber.category'])
            ->whereBetween('returned_at', [$from, $to])
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->get();

        $returnMutations = $returnedItems->map(fn (BorrowingItem $item) => [
            'date' => $item->returned_at?->format('Y-m-d H:i'),
            'type' => 'Barang dikembalikan',
            'item' => $item->serialNumber?->item_name ?? '-',
            'serial' => $item->serialNumber?->serial ?? '-',
            'category' => $item->serialNumber?->category?->name ?? '-',
            'qty' => 1,
            'actor' => $item->returned_by ?: '-',
            '_timestamp' => $item->returned_at,
        ]);

        $mutations = $incoming->map(fn (IncomingItem $row) => [
            'date' => $row->received_at?->format('Y-m-d H:i'),
            'type' => 'Barang masuk',
            'item' => $row->item_name,
            'serial' => $row->serialNumber?->serial ?? '-',
            'category' => $row->category?->name ?? '-',
            'qty' => (int) $row->qty,
            'actor' => $row->created_by ?: '-',
            '_timestamp' => $row->received_at,
        ])->concat($outgoing->map(fn (OutgoingItem $row) => [
            'date' => $row->created_at?->format('Y-m-d H:i'),
            'type' => 'Barang keluar',
            'item' => $row->serialNumber?->item_name ?? '-',
            'serial' => $row->serialNumber?->serial ?? '-',
            'category' => $row->serialNumber?->category?->name ?? '-',
            'qty' => 1,
            'actor' => $row->created_by ?: '-',
            '_timestamp' => $row->created_at,
        ]))->concat($loanMutations)
            ->concat($returnMutations)
            ->sortByDesc('_timestamp')
            ->map(function (array $row) {
            unset($row['_timestamp']);
            return $row;
        })->values();

        $reportBorrowings = $borrowings->map(fn (Borrowing $row) => [
            'date' => $row->created_at?->format('Y-m-d H:i'),
            'member_number' => $row->member_number,
            'borrower' => $row->borrower_name,
            'role' => $row->borrower_role,
            'items' => $row->items
                ->filter(fn (BorrowingItem $item) => ! $categoryId || $item->serialNumber?->category_id === $categoryId)
                ->map(fn (BorrowingItem $item) => $item->serialNumber?->item_name)
                ->filter()
                ->implode(', '),
            'qty' => (int) $row->filtered_items_count,
            'due_at' => $row->due_at?->format('Y-m-d H:i'),
            'returned_at' => $row->returned_at?->format('Y-m-d H:i') ?? 'Belum kembali',
        ])->values();

        $reportAttendance = $attendance->map(fn (Attendance $row) => [
            'date' => $row->attendance_date?->format('Y-m-d'),
            'name' => $row->user?->name ?? '-',
            'role' => $row->user?->role ?? '-',
            'check_in' => $row->check_in_at?->format('H:i') ?? '-',
            'check_out' => $row->check_out_at?->format('H:i') ?? '-',
        ])->values();

        $reportAccess = $doorLogs->map(fn (DoorLog $row) => [
            'date' => $row->at?->format('Y-m-d H:i:s'),
            'name' => $row->name,
            'role' => $row->role ?: '-',
            'door' => $row->door,
            'direction' => $row->direction,
            'result' => $row->result,
            'method' => $row->method,
            'reason' => $row->reason ?: '-',
        ])->values();

        $periodBorrowed = (int) $reportBorrowings->sum('qty');
        $returnedInPeriod = (int) BorrowingItem::query()
            ->whereBetween('returned_at', [$from, $to])
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->count();

        $dailyChart = $this->chartSeries($from, $to, $categoryId, 'day');
        $chartYear = $to->year;
        $yearStart = Carbon::create($chartYear, 1, 1)->startOfDay();
        $yearEnd = Carbon::create($chartYear, 12, 31)->endOfDay();
        if ($chartYear === now()->year) {
            $yearEnd = now()->endOfDay();
        }
        $monthlyChart = $this->chartSeries($yearStart, $yearEnd, $categoryId, 'month');

        $doorReport = ($filters['type'] ?? 'barang') === 'pintu';

        return [
            'categories' => Category::query()->orderBy('name')->get(),
            'report' => [
                'stok' => $categories,
                'mutasi' => $mutations,
                'peminjaman' => $reportBorrowings,
                'absensi' => $reportAttendance,
                'akses' => $reportAccess,
            ],
            'dashboard' => [
                'period' => $from->format('d M Y') . ' – ' . $to->format('d M Y'),
                'year' => $chartYear,
                'summary' => [
                    'incoming' => (int) $incoming->sum('qty'),
                    'outgoing' => $outgoing->count(),
                    'difference' => (int) $incoming->sum('qty') - $outgoing->count() - $periodBorrowed + $returnedInPeriod,
                    'loans' => $periodBorrowed,
                    'pending_loans' => $borrowedNow->sum(fn (Collection $rows) => $rows->count()),
                    'door_logs' => $doorLogs->count(),
                ],
                'daily_chart' => $dailyChart,
                'monthly_chart' => $monthlyChart,
                'categories' => $categories,
            ],
            'filters' => $filters,
            'doorReport' => $doorReport,
        ];
    }

    private function chartSeries(Carbon $from, Carbon $to, ?int $categoryId, string $unit): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();
        $dateFormat = $unit === 'month' ? 'Y-m' : 'Y-m-d';
        $dateSql = $unit === 'month' ? '%Y-%m' : '%Y-%m-%d';
        $dateExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('{$dateSql}', %s)"
            : "DATE_FORMAT(%s, '{$dateSql}')";

        $incomingBefore = (int) IncomingItem::query()
            ->where('received_at', '<', $start)
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->sum('qty');
        $outgoingBefore = (int) OutgoingItem::query()
            ->where('created_at', '<', $start)
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->count();
        $borrowedBefore = (int) BorrowingItem::query()
            ->whereHas('borrowing', fn ($query) => $query
                ->where('created_at', '<', $start))
            ->where(fn ($returned) => $returned
                ->whereNull('returned_at')
                ->orWhere('returned_at', '>=', $start))
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->count();

        $incoming = IncomingItem::query()
            ->selectRaw(str_replace('%s', 'received_at', $dateExpression) . ' as period, SUM(qty) as qty')
            ->whereBetween('received_at', [$start, $end])
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->groupBy('period')
            ->pluck('qty', 'period');
        $outgoing = OutgoingItem::query()
            ->selectRaw(str_replace('%s', 'created_at', $dateExpression) . ' as period, COUNT(*) as qty')
            ->whereBetween('created_at', [$start, $end])
            ->when($categoryId, fn ($query) => $query->whereHas(
                'serialNumber',
                fn ($serials) => $serials->where('category_id', $categoryId)
            ))
            ->groupBy('period')
            ->pluck('qty', 'period');
        $borrowings = DB::table('borrowing_items')
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('serial_numbers', 'serial_numbers.id', '=', 'borrowing_items.serial_number_id')
            ->when($categoryId, fn ($query) => $query->where('serial_numbers.category_id', $categoryId))
            ->whereBetween('borrowings.created_at', [$start, $end])
            ->selectRaw(str_replace('%s', 'borrowings.created_at', $dateExpression) . ' as period, COUNT(*) as qty')
            ->groupBy('period')
            ->pluck('qty', 'period');
        $returns = DB::table('borrowing_items')
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('serial_numbers', 'serial_numbers.id', '=', 'borrowing_items.serial_number_id')
            ->when($categoryId, fn ($query) => $query->where('serial_numbers.category_id', $categoryId))
            ->whereBetween('borrowing_items.returned_at', [$start, $end])
            ->selectRaw(str_replace('%s', 'borrowing_items.returned_at', $dateExpression) . ' as period, COUNT(*) as qty')
            ->groupBy('period')
            ->pluck('qty', 'period');

        $periods = [];
        $cursor = $unit === 'month' ? $start->copy()->startOfMonth() : $start->copy();
        $last = $unit === 'month' ? $end->copy()->startOfMonth() : $end->copy();
        while ($cursor <= $last) {
            $periods[] = $cursor->format($dateFormat);
            $cursor->add($unit === 'month' ? '1 month' : '1 day');
        }

        $stock = $incomingBefore - $outgoingBefore - $borrowedBefore;
        $points = [];
        foreach ($periods as $period) {
            $in = (int) ($incoming[$period] ?? 0);
            $out = (int) ($outgoing[$period] ?? 0);
            $loan = (int) ($borrowings[$period] ?? 0);
            $returned = (int) ($returns[$period] ?? 0);
            $stock = max(0, $stock + $in - $out - $loan + $returned);
            $labelDate = $unit === 'month'
                ? Carbon::createFromFormat('!Y-m', $period)->locale('id')->translatedFormat('M y')
                : Carbon::createFromFormat('Y-m-d', $period)->locale('id')->translatedFormat('d M');

            $points[] = [
                'label' => $labelDate,
                'incoming' => $in,
                'outgoing' => $out,
                'loans' => $loan,
                'stock' => $stock,
            ];
        }

        return $points;
    }

    private function downloadExcel(array $report, array $sections, string $period)
    {
        $definitions = [
            'mutasi' => [
                'Riwayat Barang',
                ['Tanggal', 'Aktivitas', 'Nama Barang', 'Serial Number', 'Kategori', 'Jumlah', 'Pelaku / Petugas'],
                ['date', 'type', 'item', 'serial', 'category', 'qty', 'actor'],
            ],
            'stok' => [
                'Stok Barang',
                ['Kategori', 'Masuk', 'Keluar', 'Selisih', 'Dipinjam Aktif', 'Stok Tersedia', 'Barang Keluar Terbanyak'],
                ['name', 'incoming', 'outgoing', 'difference', 'borrowed', 'stock', 'popular'],
            ],
            'peminjaman' => [
                'Peminjaman',
                ['Tanggal', 'Nomor Anggota', 'Nama Peminjam', 'Peran', 'Barang', 'Jumlah', 'Jatuh Tempo', 'Status Kembali'],
                ['date', 'member_number', 'borrower', 'role', 'items', 'qty', 'due_at', 'returned_at'],
            ],
            'absensi' => [
                'Absensi',
                ['Tanggal', 'Nama', 'Peran', 'Masuk', 'Pulang'],
                ['date', 'name', 'role', 'check_in', 'check_out'],
            ],
            'akses' => [
                'Riwayat Pintu',
                ['Tanggal', 'Nama', 'Peran', 'Pintu', 'Arah', 'Hasil', 'Metode', 'Keterangan'],
                ['date', 'name', 'role', 'door', 'direction', 'result', 'method', 'reason'],
            ],
        ];
        $blocks = [];

        foreach ($sections as $section) {
            [$title, $headers, $keys] = $definitions[$section];
            $rows = [];

            foreach ($report[$section] as $entry) {
                $rows[] = array_map(fn (string $key) => $entry[$key] ?? null, $keys);
            }

            $blocks[] = [
                'title' => $title,
                'headers' => $headers,
                'rows' => $rows,
            ];
        }

        return app(ExcelWorkbookExporter::class)->download(
            'laporan-gudang-' . now()->format('Ymd-His') . '.xlsx',
            [
                'name' => 'Laporan',
                'title' => 'Laporan Inventaris Gudang',
                'subtitle' => 'Periode ' . $period,
                'widths' => [22, 24, 30, 22, 28, 14, 30, 34],
                'blocks' => $blocks,
            ]
        );
    }

    private function authorizeReport(): void
    {
        $role = strtolower((string) auth()->user()?->role);

        abort_unless(
            in_array($role, ['owner', 'admin'], true),
            403,
            'Laporan hanya dapat diakses Admin atau Owner.'
        );
    }
}

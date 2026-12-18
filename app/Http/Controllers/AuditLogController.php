<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\ExcelWorkbookExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAuditLog();
        $filters = $this->filters($request);
        $audits = $this->query($filters)
            ->orderByDesc('at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AuditLog $log) => (object) [
                'id' => $log->id,
                'at' => $log->at,
                'user' => $log->user_name,
                'role' => $log->role,
                'module' => $log->module,
                'action' => $log->action,
                'description' => $log->description,
                'ip' => $log->ip,
            ]);

        return view('pages.history.audit', [
            'audits' => $audits,
            'modules' => AuditLog::query()->distinct()->orderBy('module')->pluck('module'),
            'users' => AuditLog::query()->distinct()->orderBy('user_name')->pluck('user_name'),
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): Response
    {
        $this->authorizeAuditLog();
        $format = $request->validate([
            'format' => ['nullable', 'in:csv,xlsx'],
        ])['format'] ?? 'xlsx';
        $filters = $this->filters($request);
        $query = $this->query($filters)->orderByDesc('at')->orderByDesc('id');

        if ($format === 'csv') {
            return $this->downloadCsv($query);
        }

        $rows = $query->get()->map(fn (AuditLog $log) => [
            $log->at?->format('d/m/Y H:i:s'),
            $log->user_name,
            $log->role,
            $log->module,
            $log->action,
            $log->description,
            $log->ip,
        ])->all();

        return app(ExcelWorkbookExporter::class)->download(
            'audit-log-'.now()->format('Ymd-His').'.xlsx',
            [
                'name' => 'Audit Log',
                'title' => 'Audit Log Sistem',
                'subtitle' => 'Filter tanggal: '.($filters['date'] ?: 'Semua tanggal')
                    .' · Diekspor: '.now()->format('d/m/Y H:i'),
                'blocks' => [[
                    'headers' => ['Waktu', 'Pengguna', 'Peran', 'Modul', 'Aksi', 'Keterangan', 'Alamat IP'],
                    'rows' => $rows,
                ]],
                'widths' => [22, 28, 16, 24, 18, 56, 20],
                'auto_filter' => true,
            ]
        );
    }

    private function downloadCsv(Builder $query): StreamedResponse
    {
        $safeCell = static function ($value): string {
            $value = (string) ($value ?? '');

            return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1
                ? "'".$value
                : $value;
        };

        return response()->streamDownload(function () use ($query, $safeCell): void {
            $output = fopen('php://output', 'w');

            if ($output === false) {
                throw new \RuntimeException('Tidak dapat membuat file CSV audit.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Waktu',
                'Pengguna',
                'Peran',
                'Modul',
                'Aksi',
                'Keterangan',
                'Alamat IP',
            ], ';', '"', '');

            foreach ($query->cursor() as $log) {
                fputcsv($output, array_map($safeCell, [
                    $log->at?->format('d/m/Y H:i:s'),
                    $log->user_name,
                    $log->role,
                    $log->module,
                    $log->action,
                    $log->description,
                    $log->ip,
                ]), ';', '"', '');
            }

            fclose($output);
        }, 'audit-log-'.now()->format('Ymd-His').'.csv', [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'string', 'max:80'],
            'action' => ['nullable', 'string', 'max:40'],
            'user' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $filters['date'] = $request->query->has('date')
            ? ($filters['date'] ?? '')
            : today()->toDateString();

        return $filters;
    }

    private function authorizeAuditLog(): void
    {
        abort_unless(
            in_array(strtolower((string) auth()->user()?->role), ['owner', 'admin'], true),
            403
        );
    }

    private function query(array $filters): Builder
    {
        return AuditLog::query()
            ->when($filters['q'] ?? null, function (Builder $query, string $term): void {
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('user_name', 'like', "%{$term}%")
                        ->orWhere('role', 'like', "%{$term}%")
                        ->orWhere('module', 'like', "%{$term}%")
                        ->orWhere('action', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhere('ip', 'like', "%{$term}%");
                });
            })
            ->when($filters['module'] ?? null, fn (Builder $query, string $module) => $query->where('module', $module))
            ->when($filters['action'] ?? null, fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($filters['user'] ?? null, fn (Builder $query, string $user) => $query->where('user_name', $user))
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('at', $date));
    }
}

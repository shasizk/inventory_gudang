<?php

namespace App\Http\Controllers;

use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\RfidCard;
use App\Models\SerialNumber;
use App\Models\IncomingItem;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BorrowingController extends Controller
{
    public function index(): View
    {
        $activeBorrowings = Borrowing::query()
            ->with('items.serialNumber')
            ->whereNull('returned_at')
            ->latest()
            ->get();

        $activeBorrowerBySerial = [];

        foreach ($activeBorrowings as $borrowing) {
            foreach ($borrowing->items->whereNull('returned_at') as $item) {
                if ($item->serialNumber) {
                    $activeBorrowerBySerial[$item->serialNumber->id] =
                        $borrowing->borrower_name;
                }
            }
        }

        $formatBorrowing = static function (Borrowing $borrowing, bool $returned): array {
            $items = $borrowing->items
                ->filter(fn ($item) => $returned || $item->returned_at === null)
                ->filter(fn ($item) => $item->serialNumber)
                ->values();

            $late = ! $returned && $borrowing->due_at->isPast();

            return [
                'id' => $borrowing->id,
                'borrower' => $borrowing->borrower_name,
                'memberNumber' => $borrowing->member_number,
                'role' => $borrowing->borrower_role,
                'items' => $items
                    ->map(fn ($item) => $item->serialNumber->item_name)
                    ->implode(', '),
                'toolCodes' => $items
                    ->map(fn ($item) => $item->serialNumber->serial)
                    ->all(),
                'borrowedItems' => $items
                    ->map(fn ($item) => [
                        'serial' => $item->serialNumber->serial,
                        'name' => $item->serialNumber->item_name,
                    ])
                    ->all(),
                'borrowedAt' => $borrowing->created_at->format('j M, H.i'),
                'due' => $borrowing->due_at->format('j M, H.i'),
                'state' => $returned ? 'returned' : ($late ? 'late' : 'borrowed'),
                'label' => $returned
                    ? 'Sudah dikembalikan'
                    : ($late ? 'Terlambat' : 'Dipinjam'),
                'note' => $borrowing->note ?? '',
            ];
        };

        $loans = $activeBorrowings
            ->map(fn (Borrowing $borrowing) => $formatBorrowing($borrowing, false))
            ->values();

        $history = Borrowing::query()
            ->with('items.serialNumber')
            ->whereNotNull('returned_at')
            ->latest('returned_at')
            ->get()
            ->map(fn (Borrowing $borrowing) => $formatBorrowing($borrowing, true))
            ->values();

        $tools = IncomingItem::query()
            ->with('serialNumber')
            ->whereHas('serialNumber', fn ($query) =>
                $query->whereIn('status', ['gudang', 'dipinjam'])
            )
            ->get()
            ->filter(fn (IncomingItem $incoming) => $incoming->serialNumber)
            ->map(function (IncomingItem $incoming) use ($activeBorrowerBySerial) {
                $serial = $incoming->serialNumber;
                $borrowed = $serial->status === 'dipinjam';

                return [
                    'code' => $serial->serial,
                    'name' => $incoming->item_name,
                    'location' => $borrowed
                        ? ($activeBorrowerBySerial[$serial->id] ?? 'Sedang dipinjam')
                        : 'Di rak',
                    'status' => $borrowed ? 'borrowed' : 'available',
                    'icon' => 'tool',
                ];
            })
            ->values();

        $members = RfidCard::query()
            ->where('active', true)
            ->whereNotNull('member_number')
            ->orderBy('name')
            ->get(['member_number', 'name', 'role'])
            ->map(fn (RfidCard $card) => [
                'member_number' => $card->member_number,
                'name' => $card->name,
                'role' => $card->role,
            ])
            ->values();

        return view(
            'pages.peminjaman.index',
            compact('loans', 'history', 'tools', 'members')
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'member_number' => ['required', 'string', 'max:30'],
            'serials' => ['required', 'array', 'min:1', 'max:50'],
            'serials.*' => ['required', 'string', 'max:64', 'distinct'],
            'due_at' => ['required', 'date', 'after:now'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $codes = array_map(
            static fn (string $serial): string => strtoupper(trim($serial)),
            $data['serials']
        );

        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages([
                'serials' => 'Serial yang sama tidak boleh dipilih lebih dari sekali.',
            ]);
        }

        $borrowing = DB::transaction(function () use ($data, $codes) {
            $card = RfidCard::query()
                ->where('member_number', trim($data['member_number']))
                ->where('active', true)
                ->lockForUpdate()
                ->first();

            if (! $card) {
                throw ValidationException::withMessages([
                    'member_number' => 'Anggota tidak ditemukan atau kartunya tidak aktif.',
                ]);
            }

            $serials = SerialNumber::query()
                ->whereIn('serial', $codes)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('serial');

            if ($serials->count() !== count($codes)) {
                throw ValidationException::withMessages([
                    'serials' => 'Ada serial number yang tidak terdaftar.',
                ]);
            }

            foreach ($codes as $code) {
                $serial = $serials->get($code);

                if (! $serial->incomingItem()->exists()) {
                    throw ValidationException::withMessages([
                        'serials' => "Serial {$code} belum tercatat sebagai barang masuk.",
                    ]);
                }

                if ($serial->status !== 'gudang') {
                    throw ValidationException::withMessages([
                        'serials' => "Barang {$code} tidak tersedia untuk dipinjam.",
                    ]);
                }
            }

            $borrowing = Borrowing::create([
                'member_number' => $card->member_number,
                'borrower_name' => $card->name,
                'borrower_role' => $card->role,
                'due_at' => $data['due_at'],
                'note' => $data['note'] ?? null,
            ]);

            foreach ($codes as $code) {
                $serial = $serials->get($code);

                $borrowing->items()->create([
                    'serial_number_id' => $serial->id,
                ]);

                $serial->update(['status' => 'dipinjam']);
            }

            return $borrowing->load('items.serialNumber');
        });

        return response()->json([
            'message' => 'Peminjaman berhasil disimpan.',
            'borrowing' => [
                'id' => $borrowing->id,
                'member_number' => $borrowing->member_number,
                'borrower' => $borrowing->borrower_name,
                'role' => $borrowing->borrower_role,
                'due_at' => $borrowing->due_at->toIso8601String(),
                'serials' => $borrowing->items
                    ->map(fn ($item) => $item->serialNumber?->serial)
                    ->filter()
                    ->values(),
            ],
        ], 201);
    }

    public function returnBorrowing(Request $request, int $borrowing): JsonResponse
    {
        $data = $request->validate([
            'member_barcode' => ['required', 'string', 'max:180'],
            'serials' => ['required', 'array', 'min:1', 'max:50'],
            'serials.*' => ['required', 'string', 'max:64', 'distinct'],
        ]);

        $parts = explode('|', trim($data['member_barcode']), 2);

        if (count($parts) !== 2) {
            throw ValidationException::withMessages([
                'member_barcode' => 'Scan barcode anggota yang terdaftar.',
            ]);
        }

        [$memberNumber, $barcodeName] = $parts;
        $codes = array_map(
            static fn (string $serial): string => strtoupper(trim($serial)),
            $data['serials']
        );

        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages([
                'serials' => 'Serial yang sama tidak boleh dipilih lebih dari sekali.',
            ]);
        }

        $user = $request->user();
        $returnedBy = Str::limit(
            (string) ($user?->username ?: $user?->name ?: 'Admin'),
            80,
            ''
        );
        $returnedRole = strtolower((string) ($user?->role ?? ''));

        $result = DB::transaction(function () use (
            $borrowing,
            $memberNumber,
            $barcodeName,
            $codes,
            $returnedBy,
            $returnedRole
        ) {
            $record = Borrowing::query()
                ->whereKey($borrowing)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->returned_at !== null) {
                throw ValidationException::withMessages([
                    'borrowing' => 'Peminjaman ini sudah dikembalikan.',
                ]);
            }

            $card = RfidCard::query()
                ->where('member_number', trim($memberNumber))
                ->where('active', true)
                ->lockForUpdate()
                ->first();

            $normalizeName = static fn (string $name): string => preg_replace(
                '/[^A-Z0-9]/',
                '',
                strtoupper(Str::ascii(trim($name)))
            ) ?? '';

            if (
                ! $card
                || $normalizeName($card->name) !== $normalizeName($barcodeName)
            ) {
                throw ValidationException::withMessages([
                    'member_barcode' => 'Barcode anggota tidak terdaftar atau tidak valid.',
                ]);
            }

            if ($card->member_number !== $record->member_number) {
                throw ValidationException::withMessages([
                    'member_barcode' => 'Barcode anggota tidak sesuai dengan peminjam.',
                ]);
            }

            $serials = SerialNumber::query()
                ->whereIn('serial', $codes)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('serial');

            if ($serials->count() !== count($codes)) {
                throw ValidationException::withMessages([
                    'serials' => 'Ada serial number yang tidak terdaftar.',
                ]);
            }

            $items = BorrowingItem::query()
                ->where('borrowing_id', $record->id)
                ->whereNull('returned_at')
                ->whereIn('serial_number_id', $serials->pluck('id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->count() !== count($codes)) {
                throw ValidationException::withMessages([
                    'serials' => 'Barang yang dipilih bukan bagian dari pinjaman aktif ini.',
                ]);
            }

            foreach ($items as $item) {
                $serial = $serials->firstWhere('id', $item->serial_number_id);

                if ($serial->status !== 'dipinjam') {
                    throw ValidationException::withMessages([
                        'borrowing' => "Status barang {$serial->serial} tidak sesuai untuk pengembalian.",
                    ]);
                }
            }

            $returnedAt = now();

            foreach ($items as $item) {
                $serial = $serials->firstWhere('id', $item->serial_number_id);
                $serial->update(['status' => 'gudang']);
                $item->update([
                    'returned_at' => $returnedAt,
                    'returned_by' => $returnedBy,
                    'returned_role' => $returnedRole ?: null,
                ]);
            }

            $remainingItems = $record->items()
                ->whereNull('returned_at')
                ->with('serialNumber')
                ->get();
            $fullyReturned = $remainingItems->isEmpty();

            if ($fullyReturned) {
                $record->update(['returned_at' => $returnedAt]);
            }

            return [
                'record' => $record,
                'returned_at' => $returnedAt,
                'fully_returned' => $fullyReturned,
                'remaining_serials' => $remainingItems
                    ->map(fn (BorrowingItem $item) => $item->serialNumber?->serial)
                    ->filter()
                    ->values(),
            ];
        });

        return response()->json([
            'message' => $result['fully_returned']
                ? 'Semua barang berhasil dikembalikan.'
                : 'Pengembalian dicatat. Barang lain masih berstatus dipinjam.',
            'borrowing_id' => $result['record']->id,
            'returned_at' => $result['returned_at']->toIso8601String(),
            'fully_returned' => $result['fully_returned'],
            'remaining_serials' => $result['remaining_serials'],
        ]);
    }
}
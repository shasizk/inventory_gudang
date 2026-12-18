<?php

namespace App\Http\Controllers;

use App\Models\BorrowingItem;
use App\Models\OutgoingItem;
use App\Models\SerialNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OutgoingItemController extends Controller
{
    public function index()
    {
        $outgoing = OutgoingItem::query()
            ->with(['serialNumber.category'])
            ->latest()
            ->get()
            ->map(fn (OutgoingItem $row) => (object) [
                'id' => $row->id,
                'at' => $row->created_at,
                'item_name' => $row->serialNumber?->item_name,
                'serial' => $row->serialNumber?->serial,
                'category' => $row->serialNumber?->category?->name,
                'qty' => 1,
                'stock_after' => 0,
                'user' => $row->created_by,
                'role' => $row->role,
                'source' => $row->source,
            ]);

        $borrowedItems = BorrowingItem::query()
            ->with(['borrowing', 'serialNumber.category'])
            ->get()
            ->filter(fn (BorrowingItem $item) => $item->borrowing && $item->serialNumber)
            ->map(fn (BorrowingItem $item) => (object) [
                'id' => 'borrow-' . $item->id,
                'at' => $item->created_at,
                'item_name' => $item->serialNumber->item_name,
                'serial' => $item->serialNumber->serial,
                'category' => $item->serialNumber->category?->name,
                'qty' => 1,
                'stock_after' => 0,
                'user' => $item->borrowing->borrower_name,
                'role' => $item->borrowing->borrower_role,
                'source' => 'borrowed',
            ]);

        $outgoing = $outgoing
            ->concat($borrowedItems)
            ->sortByDesc('at')
            ->values();

        return view('pages.barang-keluar.index', compact('outgoing'));
    }

    public function scan(Request $request)
    {
        $user = $request->user();
        $role = strtolower((string) ($user->role ?? 'guest'));

        if (config('app.ui_demo', app()->isLocal())) {
            $role = strtolower((string) session('ui_as', $role));
        }

        abort_unless(
            in_array($role, ['admin', 'teknisi', 'noc'], true),
            403,
            'Hanya Admin, Teknisi, atau NOC yang dapat mencatat barang keluar.'
        );

        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'qty' => ['nullable', 'integer', 'in:1'],
            'source' => ['required', 'in:scanner,camera,manual'],
        ]);

        $code = strtoupper(trim($data['code']));
        $createdBy = Str::limit(
            (string) ($user->username ?: $user->name),
            80,
            ''
        );

        try {
            return DB::transaction(function () use ($code, $data, $createdBy, $role) {
                $serial = SerialNumber::query()
                    ->where('serial', $code)
                    ->lockForUpdate()
                    ->first();

                if (! $serial || ! $serial->incomingItem()->exists()) {
                    return response()->json([
                        'message' => 'Serial number belum tercatat sebagai barang masuk.',
                    ], 404);
                }

                if ($serial->status !== 'gudang') {
                    return response()->json([
                        'message' => 'Barang ini sudah berstatus keluar atau tidak tersedia.',
                    ], 422);
                }

                $serial->update(['status' => 'keluar']);

                OutgoingItem::create([
                    'serial_number_id' => $serial->id,
                    'source' => $data['source'],
                    'created_by' => $createdBy,
                    'role' => $role,
                ]);

                return response()->json([
                    'item' => [
                        'name' => $serial->item_name,
                        'stock_after' => 0,
                        'low_stock' => true,
                        'unit' => 'unit',
                    ],
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'code' => 'Serial number ini sudah pernah dicatat sebagai barang keluar.',
            ]);
        }
    }
}
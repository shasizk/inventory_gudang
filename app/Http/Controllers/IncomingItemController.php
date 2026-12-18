<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\BorrowingItem;
use App\Models\IncomingItem;
use App\Models\SerialNumber;
use App\Services\AutoNumber;
use RuntimeException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IncomingItemController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $incoming = IncomingItem::query()
            ->with(['serialNumber', 'category'])
            ->when($filters['q'] ?? null, function ($query, $term) {
                $query->where(function ($query) use ($term) {
                    $query->where('item_name', 'like', "%{$term}%")
                        ->orWhere('supplier', 'like', "%{$term}%")
                        ->orWhereHas('serialNumber', fn ($serials) =>
                            $serials->where('serial', 'like', "%{$term}%")
                        );
                });
            })
            ->when($filters['category'] ?? null,
                fn ($query, $category) => $query->where('category_id', $category))
            ->when($filters['from'] ?? null,
                fn ($query, $date) => $query->whereDate('received_at', '>=', $date))
            ->when($filters['to'] ?? null,
                fn ($query, $date) => $query->whereDate('received_at', '<=', $date))
            ->latest('received_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (IncomingItem $row) => (object) [
                'id' => $row->id,
                'date' => $row->received_at,
                'item_name' => $row->item_name,
                'serial' => $row->serialNumber?->serial,
                'category' => $row->category?->name,
                'category_id' => $row->category_id,
                'qty' => $row->qty,
                'supplier' => $row->supplier,
                'user' => $row->created_by,
            ]);

        $returns = BorrowingItem::query()
            ->with(['borrowing', 'serialNumber.category'])
            ->whereNotNull('returned_at')
            ->when($filters['q'] ?? null, function ($query, $term) {
                $query->where(function ($query) use ($term) {
                    $query->whereHas('serialNumber', fn ($serials) =>
                        $serials->where('serial', 'like', "%{$term}%")
                            ->orWhere('item_name', 'like', "%{$term}%")
                    )->orWhereHas('borrowing', fn ($borrowings) =>
                        $borrowings->where('borrower_name', 'like', "%{$term}%")
                    );
                });
            })
            ->when($filters['category'] ?? null, fn ($query, $category) =>
                $query->whereHas('serialNumber', fn ($serials) =>
                    $serials->where('category_id', $category)
                )
            )
            ->when($filters['from'] ?? null,
                fn ($query, $date) => $query->whereDate('returned_at', '>=', $date))
            ->when($filters['to'] ?? null,
                fn ($query, $date) => $query->whereDate('returned_at', '<=', $date))
            ->latest('returned_at')
            ->paginate(15, ['*'], 'returns_page')
            ->withQueryString()
            ->through(fn (BorrowingItem $row) => (object) [
                'id' => $row->id,
                'date' => $row->returned_at,
                'item_name' => $row->serialNumber?->item_name,
                'serial' => $row->serialNumber?->serial,
                'category' => $row->serialNumber?->category?->name,
                'qty' => 1,
                'note' => 'Barang dikembalikan',
                'user' => $row->returned_by,
                'role' => $row->returned_role,
            ]);

        return view('pages.barang-masuk.index', [
            'incoming' => $incoming,
            'returns' => $returns,
            'categories' => Category::orderBy('name')->get(),
            'suppliers' => IncomingItem::query()
                ->whereNotNull('supplier')
                ->distinct()
                ->orderBy('supplier')
                ->pluck('supplier')
                ->all(),
        ]);
    }

    public function lookup(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
        ]);

        $serial = SerialNumber::query()
            ->where('serial', strtoupper(trim($data['code'])))
            ->first();

        return response()->json([
            'found' => $serial !== null,
            'item' => $serial ? [
                'name' => $serial->item_name,
                'category_id' => $serial->category_id,
                'supplier' => null,
            ] : null,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();

        $data = $request->validate([
            'serial' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/()-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'supplier' => ['required', 'string', 'max:100'],
        ], [
            'serial.regex' => 'Format barcode tidak didukung.',
            'name.required' => 'Nama barang wajib diisi untuk barcode baru.',
            'category_id.required' => 'Pilih kategori barang.',
            'supplier.required' => 'Supplier wajib diisi.',
        ]);

        $serialCode = strtoupper(trim($data['serial']));
        $user = auth()->user();
        $recordedBy = Str::limit((string) ($user->username ?: $user->name), 20, '');

        try {
            DB::transaction(function () use ($data, $serialCode, $recordedBy) {
                $serial = SerialNumber::query()
                    ->where('serial', $serialCode)
                    ->lockForUpdate()
                    ->first();

                if ($serial?->incomingItem()->exists()) {
                    throw ValidationException::withMessages([
                        'serial' => 'Barang dengan serial number ini sudah tercatat sebagai barang masuk.',
                    ]);
                }

                if (! $serial) {
                    $snNo = null;

                    for ($attempt = 0; $attempt < 5; $attempt++) {
                        $candidate = AutoNumber::next('sn_no', $recordedBy);

                        $taken = SerialNumber::query()
                            ->where('serial', $candidate)
                            ->orWhere('sn_no', $candidate)
                            ->exists();

                        if (! $taken) {
                            $snNo = $candidate;
                            break;
                        }
                    }

                    if (! $snNo) {
                        throw new RuntimeException(
                            'Gagal membuat nomor SN internal. Periksa konfigurasi autonumber sn_no.'
                        );
                    }

                    $serial = SerialNumber::create([
                        'sn_no' => $snNo,
                        'serial' => $serialCode,
                        'item_name' => $data['name'],
                        'category_id' => $data['category_id'],
                        'source' => 'pabrik',
                        'status' => 'gudang',
                        'created_by' => $recordedBy,
                    ]);
                } else {
                    $serial->update([
                        'category_id' => $data['category_id'],
                        'status' => 'gudang',
                    ]);
                }

                IncomingItem::create([
                    'serial_number_id' => $serial->id,
                    'category_id' => $data['category_id'],
                    'item_name' => $serial->item_name,
                    'qty' => 1,
                    'supplier' => $data['supplier'],
                    'received_at' => now(),
                    'created_by' => $recordedBy,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'serial' => 'Serial number tersebut sudah terdaftar atau sudah dicatat sebagai barang masuk.',
            ]);
        }

        return redirect()
            ->route('barang-masuk.index')
            ->with('success', 'Barang masuk berhasil dicatat.');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeManage();

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'supplier' => ['required', 'string', 'max:100'],
        ]);

        $incoming = IncomingItem::findOrFail($id);

        DB::transaction(function () use ($incoming, $data) {
            $incoming->update([
                'category_id' => $data['category_id'],
                'supplier' => $data['supplier'],
            ]);

            $incoming->serialNumber()->update([
                'category_id' => $data['category_id'],
            ]);
        });

        return back()->with('success', 'Data barang masuk diperbarui.');
    }

    public function destroy(int $id)
    {
        $this->authorizeManage();

        $incoming = IncomingItem::with('serialNumber')->findOrFail($id);
        $serial = $incoming->serialNumber;

        if ($serial?->status === 'keluar') {
            return back()->with('error', 'Barang sudah keluar gudang dan tidak dapat dihapus.');
        }

        // Relasi di database menghapus incoming_items ketika serial number dihapus.
        $serial?->delete();

        return back()->with('success', 'Data barang masuk dihapus.');
    }

    private function authorizeManage(): void
    {
        $role = strtolower((string) auth()->user()->role);

        abort_unless(
            in_array($role, ['owner', 'admin'], true),
            403,
            'Hanya Admin atau Owner yang dapat mengelola barang masuk.'
        );
    }
}
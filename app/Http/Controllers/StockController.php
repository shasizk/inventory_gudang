<?php

namespace App\Http\Controllers;

use App\Models\BorrowingItem;
use App\Models\IncomingItem;
use App\Models\OutgoingItem;
use App\Models\StockSetting;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:aman,menipis,habis'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $incomingGroups = IncomingItem::query()
            ->with('category')
            ->get()
            ->groupBy(fn (IncomingItem $incoming) =>
                $incoming->category_id . '|' . trim($incoming->item_name)
            );

        $outgoingGroups = OutgoingItem::query()
            ->with('serialNumber.category')
            ->get()
            ->groupBy(fn (OutgoingItem $outgoing) =>
                ($outgoing->serialNumber?->category_id ?? 0)
                . '|'
                . trim((string) ($outgoing->serialNumber?->item_name ?? ''))
            );

        $borrowedGroups = BorrowingItem::query()
            ->with(['borrowing', 'serialNumber.category'])
            ->whereNull('returned_at')
            ->whereHas('borrowing', fn ($query) => $query->whereNull('returned_at'))
            ->get()
            ->groupBy(fn (BorrowingItem $item) =>
                ($item->serialNumber?->category_id ?? 0)
                . '|'
                . trim((string) ($item->serialNumber?->item_name ?? ''))
            );

        $keys = collect()
            ->merge($incomingGroups->keys())
            ->merge($outgoingGroups->keys())
            ->merge($borrowedGroups->keys())
            ->filter(fn ($key) => $key && ! str_starts_with($key, '0|'))
            ->unique()
            ->values();

        $stocks = $keys->map(function (string $key) use (
            $incomingGroups,
            $outgoingGroups,
            $borrowedGroups
        ) {
            [$categoryId, $itemName] = explode('|', $key, 2);

            $incomingRows = $incomingGroups->get($key, collect());
            $outgoingRows = $outgoingGroups->get($key, collect());
            $borrowedRows = $borrowedGroups->get($key, collect());

            $category = $incomingRows->first()?->category
                ?? $outgoingRows->first()?->serialNumber?->category
                ?? $borrowedRows->first()?->serialNumber?->category;

            $totalIn = (int) $incomingRows->sum(
                fn (IncomingItem $incoming) => (int) $incoming->qty
            );
            $totalOut = (int) $outgoingRows->count();
            $totalBorrowed = (int) $borrowedRows->count();

            $setting = StockSetting::query()->firstOrCreate(
                [
                    'category_id' => (int) $categoryId,
                    'item_name' => $itemName,
                ],
                [
                    'min_stock' => 0,
                    'unit' => 'unit',
                ]
            );

            $lastOutAt = $outgoingRows
                ->map(fn (OutgoingItem $outgoing) => $outgoing->created_at)
                ->filter()
                ->max();

            return (object) [
                'id' => $setting->id,
                'category_id' => (int) $categoryId,
                'name' => $itemName,
                'category' => $category?->name ?? '-',
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'active_borrowed' => $totalBorrowed,
                'stock' => max(0, $totalIn - $totalOut - $totalBorrowed),
                'min_stock' => (int) $setting->min_stock,
                'unit' => $setting->unit ?: 'unit',
                'last_out_at' => $lastOutAt,
            ];
        });

        $search = trim((string) ($filters['q'] ?? ''));

        if ($search !== '') {
            $stocks = $stocks->filter(function ($stock) use ($search) {
                $needle = mb_strtolower($search);

                return str_contains(mb_strtolower($stock->name), $needle)
                    || str_contains(mb_strtolower((string) $stock->category), $needle);
            })->values();
        }

        $counts = [
            'all' => $stocks->count(),
            'aman' => $stocks->filter(fn ($stock) => $this->status($stock) === 'aman')->count(),
            'menipis' => $stocks->filter(fn ($stock) => $this->status($stock) === 'menipis')->count(),
            'habis' => $stocks->filter(fn ($stock) => $this->status($stock) === 'habis')->count(),
        ];

        if ($status = $filters['status'] ?? null) {
            $stocks = $stocks
                ->filter(fn ($stock) => $this->status($stock) === $status)
                ->values();
        }

        return view('pages.barang-keluar.stok', [
            'stocks' => $stocks,
            'summary' => [
                'all' => $counts['all'],
                'aman' => $counts['aman'],
                'menipis' => $counts['menipis'],
                'habis' => $counts['habis'],
            ],
        ]);
    }

    public function updateMinimum(Request $request)
    {
        $role = strtolower((string) auth()->user()->role);

        abort_unless(
            in_array($role, ['owner', 'admin'], true),
            403,
            'Hanya Owner atau Admin yang dapat mengubah batas minimum.'
        );

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'item_name' => ['required', 'string', 'max:120'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        StockSetting::query()->updateOrCreate(
            [
                'category_id' => $data['category_id'],
                'item_name' => $data['item_name'],
            ],
            [
                'min_stock' => (int) $data['min_stock'],
            ]
        );

        return back()->with('success', 'Batas minimum stok diperbarui.');
    }

    private function status(object $stock): string
    {
        $qty = (int) $stock->stock;
        $min = (int) $stock->min_stock;

        if ($qty <= 0) {
            return 'habis';
        }

        if ($qty <= $min) {
            return 'menipis';
        }

        return 'aman';
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\BorrowingItem;
use App\Models\IncomingItem;
use App\Models\OutgoingItem;
use App\Models\StockSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    public function circulation(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'range' => ['nullable', 'in:7d,14d,30d'],
        ]);
        $days = (int) rtrim($filters['range'] ?? '14d', 'd');
        $start = today()->subDays($days - 1);
        $end = today()->endOfDay();

        $incomingByDate = IncomingItem::query()
            ->whereBetween('received_at', [$start, $end])
            ->get(['received_at', 'qty'])
            ->groupBy(fn (IncomingItem $item) => $item->received_at->toDateString())
            ->map(fn (Collection $items) => (int) $items->sum('qty'));

        $outgoingByDate = OutgoingItem::query()
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at'])
            ->groupBy(fn (OutgoingItem $item) => $item->created_at->toDateString())
            ->map(fn (Collection $items) => $items->count());

        $labels = [];
        $incoming = [];
        $outgoing = [];

        for ($date = $start->copy(); $date->lte(today()); $date->addDay()) {
            $dateKey = $date->toDateString();
            $labels[] = $date->locale('id')->translatedFormat('d M');
            $incoming[] = (int) ($incomingByDate->get($dateKey, 0));
            $outgoing[] = (int) ($outgoingByDate->get($dateKey, 0));
        }

        return response()->json([
            'labels' => $labels,
            'in' => $incoming,
            'out' => $outgoing,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function index()
    {
        $key = fn (int|string $categoryId, string $name): string => (int) $categoryId.'|'.trim($name);

        $incoming = IncomingItem::query()
            ->with(['category', 'serialNumber.category'])
            ->get();

        $outgoing = OutgoingItem::query()
            ->with(['serialNumber.category'])
            ->get();

        $borrowed = BorrowingItem::query()
            ->with(['borrowing', 'serialNumber.category'])
            ->whereNull('returned_at')
            ->whereHas('borrowing', fn ($query) => $query->whereNull('returned_at'))
            ->get();

        $incomingByKey = $incoming->groupBy(fn (IncomingItem $row) => $key($row->category_id, $row->item_name)
        );

        $outgoingByKey = $outgoing->groupBy(fn (OutgoingItem $row) => $key(
            $row->serialNumber?->category_id ?? 0,
            $row->serialNumber?->item_name ?? ''
        )
        );

        $borrowedByKey = $borrowed->groupBy(fn (BorrowingItem $row) => $key(
            $row->serialNumber?->category_id ?? 0,
            $row->serialNumber?->item_name ?? ''
        )
        );

        $settings = StockSetting::query()->get()->keyBy(
            fn (StockSetting $setting) => $key($setting->category_id, $setting->item_name)
        );

        $keys = collect()
            ->merge($incomingByKey->keys())
            ->merge($outgoingByKey->keys())
            ->merge($borrowedByKey->keys())
            ->filter(fn ($itemKey) => $itemKey && ! str_starts_with($itemKey, '0|'))
            ->unique()
            ->values();

        $stocks = $keys->map(function ($itemKey) use (
            $incomingByKey,
            $outgoingByKey,
            $borrowedByKey,
            $settings

        ) {
            [$categoryId, $name] = explode('|', $itemKey, 2);

            $incomingRows = $incomingByKey->get($itemKey, collect());
            $outgoingRows = $outgoingByKey->get($itemKey, collect());
            $borrowedRows = $borrowedByKey->get($itemKey, collect());

            $category = $incomingRows->first()?->category
                ?? $outgoingRows->first()?->serialNumber?->category
                ?? $borrowedRows->first()?->serialNumber?->category;

            $totalIn = (int) $incomingRows->sum(
                fn (IncomingItem $row) => (int) $row->qty
            );
            $totalOut = (int) $outgoingRows->count();
            $totalBorrowed = (int) $borrowedRows->count();
            $stock = max(0, $totalIn - $totalOut - $totalBorrowed);

            $setting = $settings->get($itemKey);

            return (object) [
                'category_id' => (int) $categoryId,
                'name' => $name,
                'category' => $category?->name,
                'stock' => $stock,
                'min_stock' => (int) ($setting?->min_stock ?? 0),
                'unit' => $setting?->unit ?: 'unit',
                'total_out' => $totalOut,
            ];
        })->values();

        $inToday = (int) IncomingItem::query()
            ->whereDate('received_at', today())
            ->sum('qty');

        $outToday = (int) OutgoingItem::query()
            ->whereDate('created_at', today())
            ->count();

        $lowStock = $stocks
            ->filter(fn ($row) => $row->stock <= $row->min_stock)
            ->sortBy('stock')
            ->values();

        $topOut = $stocks
            ->sortByDesc('total_out')
            ->take(5)
            ->map(fn ($row) => (object) [
                'name' => $row->name,
                'qty' => $row->total_out,
                'unit' => $row->unit,
            ])
            ->values();

        $stockSummary = [
            'aman' => $stocks->filter(
                fn ($row) => $row->stock > $row->min_stock
            )->count(),
            'menipis' => $stocks->filter(
                fn ($row) => $row->stock > 0 && $row->stock <= $row->min_stock
            )->count(),
            'habis' => $stocks->filter(
                fn ($row) => $row->stock <= 0
            )->count(),
        ];

        return view('pages.dashboard', [
            'stats' => [
                'stock_total' => (int) $stocks->sum('stock'),
                'sku' => (int) $stocks->count(),
                'in_today' => $inToday,
                'out_today' => $outToday,
                'low_stock' => (int) $lowStock->count(),
                'people_inside' => 2, // tetap sementara sampai backend pintu terhubung
            ],
            'stocks' => $stocks,
            'lowStock' => $lowStock,
            'stockSummary' => $stockSummary,
            'topOut' => $topOut,
        ]);
    }
}

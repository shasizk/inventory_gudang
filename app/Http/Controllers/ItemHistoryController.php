<?php

namespace App\Http\Controllers;

use App\Models\IncomingItem;
use App\Models\OutgoingItem;
use Illuminate\Http\Request;

class ItemHistoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:in,out'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $incoming = IncomingItem::query()
            ->with(['serialNumber.category'])
            ->get()
            ->map(function (IncomingItem $row) {
                $serial = $row->serialNumber;

                return [
                    'id' => 'in-' . $row->id,
                    'at' => $row->received_at,
                    'item_name' => $row->item_name,
                    'serial' => $serial?->serial ?? '-',
                    'category_id' => $row->category_id,
                    'category' => $row->category?->name,
                    'type' => 'in',
                    'qty' => (int) $row->qty,
                    'user' => $row->created_by,
                    'role' => null,
                    'source' => 'barang masuk',
                    'stock_after' => 0,
                ];
            });

        $outgoing = OutgoingItem::query()
            ->with(['serialNumber.category'])
            ->get()
            ->map(function (OutgoingItem $row) {
                $serial = $row->serialNumber;

                return [
                    'id' => 'out-' . $row->id,
                    'at' => $row->created_at,
                    'item_name' => $serial?->item_name ?? '',
                    'serial' => $serial?->serial ?? '-',
                    'category_id' => $serial?->category_id ?? 0,
                    'category' => $serial?->category?->name,
                    'type' => 'out',
                    'qty' => 1,
                    'user' => $row->created_by,
                    'role' => $row->role,
                    'source' => $row->source,
                    'stock_after' => 0,
                ];
            });

        $movements = $incoming
            ->concat($outgoing)
            ->sortBy(fn (array $movement) => $movement['at'])
            ->values();

        $runningStock = [];

        foreach ($movements as $index => $movement) {
            $key = $movement['category_id'] . '|' . trim($movement['item_name']);
            $runningStock[$key] = $runningStock[$key] ?? 0;
            $runningStock[$key] += $movement['type'] === 'in'
                ? $movement['qty']
                : -$movement['qty'];
            $movement['stock_after'] = max(0, $runningStock[$key]);
            $movements->put($index, $movement);
        }

        $movements = $movements->sortByDesc(fn (array $movement) => $movement['at'])->values();

        $query = trim((string) ($filters['q'] ?? ''));

        $movements = $movements->filter(function (array $movement) use ($filters, $query) {
            if (! empty($filters['type']) && $movement['type'] !== $filters['type']) {
                return false;
            }

            if (! empty($filters['from']) && $movement['at']->toDateString() < $filters['from']) {
                return false;
            }

            if (! empty($filters['to']) && $movement['at']->toDateString() > $filters['to']) {
                return false;
            }

            if ($query !== '') {
                $haystack = mb_strtolower(
                    implode(' ', [
                        $movement['item_name'],
                        $movement['serial'],
                        $movement['user'] ?? '',
                    ])
                );

                if (! str_contains($haystack, mb_strtolower($query))) {
                    return false;
                }
            }

            return true;
        })->map(fn (array $movement) => (object) $movement)->values();

        return view('pages.history.barang', compact('movements'));
    }
}

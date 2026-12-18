<?php

namespace App\Http\Controllers;

use App\Models\RfidCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RfidCardController extends Controller
{
    /**
     * Menampilkan daftar kartu RFID di halaman User Management -> Kartu.
     */
    public function index(Request $request): View
{
    $filter = strtolower((string) $request->input('filter', 'all'));
    $allowedFilters = ['all', 'blocked', 'owner', 'admin', 'teknisi', 'noc'];

    if (! in_array($filter, $allowedFilters, true)) {
        $filter = 'all';
    }

    $roleCounts = RfidCard::query()
        ->selectRaw('LOWER(role) as role, COUNT(*) as aggregate')
        ->groupByRaw('LOWER(role)')
        ->pluck('aggregate', 'role')
        ->all();

    $roleCounts = array_replace([
        'owner' => 0,
        'admin' => 0,
        'teknisi' => 0,
        'noc' => 0,
    ], $roleCounts);

    $cardCounts = [
        'all' => RfidCard::query()->count(),
        'blocked' => RfidCard::query()->where('active', false)->count(),
    ];

    $search = trim((string) ($request->input('q') ?: $request->input('search', '')));
    $query = RfidCard::query();

    if ($search !== '') {
        $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('uid', 'like', "%{$search}%");
        });
    }

    if ($filter === 'blocked') {
        $query->where('active', false);
    } elseif ($filter !== 'all') {
        $query->whereRaw('LOWER(role) = ?', [$filter]);
    }

    $cards = $query->orderBy('name')->get();

    return view('pages.users.cards', compact('cards', 'filter', 'cardCounts', 'roleCounts'));
}

    /**
     * Mendaftarkan kartu baru dari modal web.
     */
    public function store(Request $request): RedirectResponse
    {
        // Normalisasi UID: hapus semua spasi, jadikan kapital
        $cleanUid = strtoupper(preg_replace('/\s+/', '', $request->input('uid')));
        $request->merge(['uid' => $cleanUid]);
        $validated = $request->validate([
            'uid' => ['required', 'string', 'max:50', 'unique:rfid_cards,uid'],
            'name' => ['required', 'string', 'max:80'],
            'role' => ['required', 'string', 'in:owner,admin,teknisi,noc'],
            'member_number' => ['required', 'string', 'max:30', 'unique:rfid_cards,member_number'],
            'active' => ['nullable'],
        ]);

        // Format UID agar rapi: bersihkan spasi ganda, jadikan huruf kapital
        $validated['uid'] = strtoupper(preg_replace('/\s+/', '', trim($validated['uid'])));
        $validated['active'] = $request->boolean('active', true);

        RfidCard::create($validated);

        return redirect()->route('cards.index')->with('success', "Kartu untuk {$validated['name']} berhasil didaftarkan.");
    }

    /**
     * Memperbarui data kartu (Nama, Role, atau status Aktif/Blokir).
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $card = RfidCard::findOrFail($id);

        $validated = $request->validate([
            'uid' => ['required', 'string', 'max:50', 'unique:rfid_cards,uid,' . $card->id],
            'name' => ['required', 'string', 'max:80'],
            'role' => ['required', 'string', 'in:owner,admin,teknisi,noc'],
            'active' => ['nullable'],
        ]);

        $validated['uid'] = strtoupper(preg_replace('/\s+/', '', trim($validated['uid'])));
        $validated['active'] = $request->boolean('active', false);

        $card->update($validated);

        return redirect()->route('cards.index')->with('success', "Data kartu {$card->name} berhasil diperbarui.");
    }

    /**
     * Menghapus kartu dari sistem.
     */
    public function destroy(int $id): RedirectResponse
    {
        $card = RfidCard::findOrFail($id);
        $name = $card->name;
        $card->delete();

        return redirect()->route('cards.index')->with('success', "Kartu {$name} telah dihapus dari sistem.");
    }

    public function reserveMemberNumber()
    {
        $user = auth()->user();
        $by = \Illuminate\Support\Str::limit(
            (string) ($user->username ?: $user->name),
            20,
            ''
        );

        return response()->json([
            'member_number' => \App\Services\AutoNumber::next('anggota', $by),
        ]);
    }

    public function lookupBarcode(Request $request)
    {
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:180'],
        ]);

        $parts = explode('|', trim($data['barcode']), 2);

        if (count($parts) !== 2) {
            return response()->json(['message' => 'Nama tidak terdaftar.'], 422);
        }

        [$memberNumber, $barcodeName] = $parts;

        $card = RfidCard::query()
            ->where('member_number', trim($memberNumber))
            ->where('active', true)
            ->first();

        $normalizeName = static fn (string $name): string => preg_replace(
            '/[^A-Z0-9]/',
            '',
            strtoupper(\Illuminate\Support\Str::ascii(trim($name)))
        ) ?? '';

        if (! $card || $normalizeName($card->name) !== $normalizeName($barcodeName)) {
            return response()->json(['message' => 'Nama tidak terdaftar.'], 422);
        }

        return response()->json([
            'member' => [
                'member_number' => $card->member_number,
                'name' => $card->name,
                'role' => $card->role,
            ],
        ]);
    }
}



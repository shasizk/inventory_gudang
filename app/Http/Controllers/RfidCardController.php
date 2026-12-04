<?php

namespace App\Http\Controllers;

use App\Models\RfidCard;
use App\Models\RfidCardTemplate;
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
        $templates = RfidCardTemplate::orderBy('name')->get();
        $query = RfidCard::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('uid', 'like', "%{$search}%");
            });
        }

        if ($role = $request->input('role')) {
            $query->where('role', $role);
        }

        $cards = $query->orderBy('name', 'asc')->get();

        return view('pages.users.cards', compact('cards', 'templates'));
    }

    /**
     * Mendaftarkan kartu baru dari modal web.
     */
    public function store(Request $request): RedirectResponse
    {
        $cleanUid = strtoupper(preg_replace('/\s+/', '', (string) $request->input('uid')));
        $request->merge(['uid' => $cleanUid]);

        $validated = $request->validate([
            'uid' => ['required', 'string', 'max:50', 'unique:rfid_cards,uid'],
            'name' => ['required', 'string', 'max:80'],
            'role' => ['required', 'string', 'in:owner,admin,teknisi,noc'],
            'active' => ['nullable'],
            'template_id' => ['nullable', 'exists:rfid_card_templates,id'],
            'photo' => ['nullable', 'required_with:template_id', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photo_crop' => ['nullable', 'array'],
            'photo_crop.x' => ['nullable', 'numeric', 'between:-1,1'],
            'photo_crop.y' => ['nullable', 'numeric', 'between:-1,1'],
            'photo_crop.zoom' => ['nullable', 'numeric', 'between:1,3'],
        ]);

        $photoPath = $request->file('photo')?->store('rfid-photos', 'public');

        $validated['uid'] = strtoupper(preg_replace('/\s+/', '', trim($validated['uid'])));
        $validated['active'] = $request->boolean('active', true);

        RfidCard::create([
            'uid' => $validated['uid'],
            'name' => $validated['name'],
            'role' => $validated['role'],
            'active' => $validated['active'],
            'template_id' => $validated['template_id'] ?? null,
            'photo_path' => $photoPath,
            'photo_crop' => $validated['photo_crop'] ?? null,
        ]);

        return redirect()
            ->route('cards.index')
            ->with('success', "Kartu untuk {$validated['name']} berhasil didaftarkan.");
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

        return redirect()
            ->route('cards.index')
            ->with('success', "Data kartu {$card->name} berhasil diperbarui.");
    }

    /**
     * Menghapus kartu dari sistem.
     */
    public function destroy(int $id): RedirectResponse
    {
        $card = RfidCard::findOrFail($id);
        $name = $card->name;
        $card->delete();

        return redirect()
            ->route('cards.index')
            ->with('success', "Kartu {$name} telah dihapus dari sistem.");
    }
}
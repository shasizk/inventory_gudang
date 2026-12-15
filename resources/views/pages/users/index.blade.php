{{-- $users : {id, username, email, role, last_login_at (Carbon|null)} --}}
@extends('layouts.app')
@section('title', 'Akun web')
@section('section', 'User management')

@section('content')
@php
$__missing = array_values(array_diff(['users'], array_keys(get_defined_vars())));
$users ??= collect();

$rowsList = collect(
$users instanceof \Illuminate\Contracts\Pagination\Paginator
? $users->items()
: $users
);

$owners = $rowsList->filter(fn ($user) => strtolower((string) $user->role) === 'owner');
$lastOwnerId = $owners->count() === 1 ? $owners->first()->id : null;
$me = auth()->id();

$permissionRows = [
['label' => 'Ringkasan', 'roles' => ['owner', 'admin']],
['label' => 'Barang masuk, Serial, Kategori', 'roles' => ['owner']],
['label' => 'Stok & Barang keluar (scan)', 'roles' => ['admin', 'teknisi', 'noc']],
['label' => 'Peminjaman alat', 'roles' => ['owner', 'admin']],
['label' => 'Absensi', 'roles' => ['owner', 'admin', 'teknisi', 'noc']],
['label' => 'Kartu RFID, Akun web', 'roles' => ['owner', 'admin']],
['label' => 'Laporan, Riwayat, Audit log', 'roles' => ['owner', 'admin']],
];
@endphp

<x-dev-missing :vars="$__missing" />

<x-page-header
    title="Akun web"
    description="Akun untuk masuk ke aplikasi ini. Kartu RFID untuk pintu diatur terpisah di menu Kartu RFID.">
    <x-slot:actions>
        <x-button icon="plus" x-on:click="$dispatch('open-modal', { name: 'user-form', mode: 'create' })">
            Tambah akun
        </x-button>
    </x-slot:actions>
</x-page-header>

<div
    class="grid items-start gap-4 xl:grid-cols-[minmax(0,2.1fr)_minmax(260px,.9fr)]"
    x-data="{ filter: 'all', search: '' }">
    <x-table
        :rows="$users"
        empty-icon="users"
        empty-title="Belum ada akun"
        empty-text="Tambahkan akun untuk Admin, Teknisi, atau NOC.">
        <x-slot:toolbar>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="btn"
                        x-bind:class="filter === 'all' ? 'btn-primary' : 'btn-secondary'"
                        x-on:click="filter = 'all'">
                        Semua · {{ $rowsList->count() }}
                    </button>
                    <button
                        type="button"
                        class="btn"
                        x-bind:class="filter === 'unverified' ? 'btn-primary' : 'btn-secondary'"
                        x-on:click="filter = 'unverified'">
                        Belum verifikasi · {{ $rowsList->filter(fn ($user) => ! $user->email_verified_at)->count() }}
                    </button>
                </div>

                <label class="relative min-w-[220px] flex-1 sm:max-w-sm">
                    <span class="sr-only">Cari nama atau email</span>
                    <x-icon name="search" :size="18" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-400" />
                    <input
                        type="search"
                        x-model="search"
                        placeholder="Cari nama atau email"
                        class="input pl-9">
                </label>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Nama</th>
                <th>Peran</th>
                <th>Email</th>
                <th>Terakhir masuk</th>
                <th class="w-px"><span class="sr-only">Aksi</span></th>
            </tr>
        </x-slot:head>

        @foreach ($users as $u)
        @php
        $role = strtolower((string) $u->role);
        $isVerified = $u->email_verified_at !== null;
        $isMe = $me !== null && (string) $me === (string) $u->id;
        $locked = ($lastOwnerId !== null && (string) $u->id === (string) $lastOwnerId) || $isMe;
        $searchText = strtolower(($u->name ?? '') . ' ' . $u->username . ' ' . $u->email);
        @endphp

        <tr
            data-verified="{{ $isVerified ? '1' : '0' }}"
            data-search="{{ $searchText }}"
            x-show="(filter === 'all' || $el.dataset.verified === '0') && (!search || $el.dataset.search.includes(search.toLowerCase()))">
            <td>
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-concrete-100 text-sm font-semibold text-ink-800">
                        {{ $u->initials }}
                    </span>
                    <div class="min-w-0">
                        <div class="truncate font-semibold text-ink-900">{{ $u->name ?: $u->username }}</div>
                        <div class="truncate text-xs text-ink-500">{{ '@' . $u->username }}</div>
                    </div>
                </div>
            </td>

            <td><x-status-badge :status="$u->role" /></td>

            <td>
                <div class="text-ink-800">{{ $u->email }}</div>
                @if ($isVerified)
                <div class="text-xs text-success-700">Terverifikasi</div>
                @else
                <div class="flex flex-wrap items-center gap-1 text-xs text-out-600">
                    <span>Menunggu kode OTP ·</span>
                    <form method="POST" action="{{ route('users.otp.resend', $u) }}">
                        @csrf
                        <button type="submit" class="font-semibold underline underline-offset-2 hover:text-out-800">
                            Kirim ulang
                        </button>
                    </form>
                </div>
                @endif
            </td>

            <td class="text-ink-500">
                <x-cell.datetime :value="$u->last_login_at" mode="inline" empty="Belum pernah" />
            </td>

            <td>
                <div class="flex justify-end gap-1">
                    <button
                        type="button"
                        class="btn btn-ghost btn-icon"
                        aria-label="Ubah akun {{ $u->username }}"
                        x-on:click="$dispatch('open-modal', { name: 'user-form', mode: 'edit', data: @js(['id' => $u->id, 'username' => $u->username, 'email' => $u->email, 'role' => $u->role]) })">
                        <x-icon name="edit" :size="18" />
                    </button>

                    @if ($locked)
                    <span
                        class="btn btn-ghost btn-icon cursor-not-allowed opacity-40"
                        tabindex="0"
                        role="img"
                        title="{{ $isMe ? 'Akun yang sedang dipakai tidak bisa dihapus' : 'Minimal harus ada satu akun Owner' }}"
                        aria-label="Hapus tidak tersedia">
                        <x-icon name="trash" :size="18" />
                    </span>
                    @else
                    <button
                        type="button"
                        class="btn btn-ghost btn-icon hover:bg-bad-50! hover:text-bad-700!"
                        aria-label="Hapus akun {{ $u->username }}"
                        x-on:click="$dispatch('confirm-delete', { url: @js(route('users.destroy', $u->id)), label: @js('Akun ' . $u->username) })">
                        <x-icon name="trash" :size="18" />
                    </button>
                    @endif
                </div>
            </td>
        </tr>
        @endforeach
    </x-table>

    <section class="panel overflow-hidden">
        <header class="border-b border-concrete-100 px-4 py-4">
            <h2 class="font-semibold text-ink-900">Hak akses per peran</h2>
            <p class="mt-1 text-sm text-ink-500">Supaya jelas siapa boleh apa.</p>
        </header>

        <div class="overflow-x-auto">
            <table class="tbl min-w-[390px]">
                <thead>
                    <tr>
                        <th>Menu</th>
                        <th class="text-center">Own</th>
                        <th class="text-center">Adm</th>
                        <th class="text-center">Tek</th>
                        <th class="text-center">NOC</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permissionRows as $permission)
                    <tr>
                        <td class="whitespace-normal">{{ $permission['label'] }}</td>
                        @foreach (['owner', 'admin', 'teknisi', 'noc'] as $permissionRole)
                        <td class="text-center">
                            @if (in_array($permissionRole, $permission['roles'], true))
                            <span class="font-semibold text-success-700" aria-label="Diizinkan">✓</span>
                            @else
                            <span class="text-ink-300" aria-label="Tidak diizinkan">–</span>
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="border-t border-concrete-100 px-4 py-3 text-xs leading-relaxed text-ink-500">
            Owner mencatat barang masuk. Admin, Teknisi, dan NOC mencatat barang keluar sesuai hak akses.
        </p>
    </section>
</div>
@endsection
@push('modals')
<x-modal name="user-form" size="md">
    <form method="POST" x-bind:action="action" x-on:submit="guard($event)"
        x-data="crudForm({
                  name: 'user-form',
                  storeUrl: @js(route('users.store')),
                  updateUrl: @js(route('users.update', '__ID__')),
                  defaults: { username: '', email: '', role: 'teknisi' },
                  old: @js(old() ? \Illuminate\Support\Arr::except(old(), ['password', 'password_confirmation']) : null),
                  reopen: @js($errors->any()),
              })"
        x-on:open-modal.window="open($event.detail)">
        @csrf
        <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
        <input type="hidden" name="_editing" x-bind:value="editing ?? ''">

        <header class="modal-head">
            <h2 class="modal-title" x-text="editing ? 'Ubah akun' : 'Tambah akun'"></h2>
            <x-modal-close name="user-form" />
        </header>
        <div class="modal-body">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field label="Username" name="username" required>
                    <input id="username" name="username" x-model="form.username" required maxlength="40" autocomplete="off" class="input @error('username') input-error @enderror" placeholder="rizky.teknisi">
                </x-field>
                <x-field label="Peran" name="role" required>
                    <select id="role" name="role" x-model="form.role" required class="input @error('role') input-error @enderror">
                        <option value="owner">Owner</option>
                        <option value="admin">Admin</option>
                        <option value="teknisi">Teknisi</option>
                        <option value="noc">NOC</option>
                    </select>
                </x-field>
            </div>
            <x-field label="Email" name="email" required>
                <input id="email" type="email" name="email" x-model="form.email" required class="input @error('email') input-error @enderror" placeholder="nama@perusahaan.co.id">
            </x-field>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field label="Kata sandi" name="password">
                    <input id="password" type="password" name="password" autocomplete="new-password" minlength="8" x-bind:required="!editing" class="input @error('password') input-error @enderror">
                </x-field>
                <x-field label="Ulangi kata sandi" name="password_confirmation">
                    <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" x-bind:required="!editing" class="input">
                </x-field>
            </div>
            <p class="hint mt-0!" x-text="editing ? 'Kosongkan kata sandi bila tidak ingin mengubahnya.' : 'Minimal 8 karakter.'"></p>
            <div x-show="editing && String(editing) === String(@js($lastOwnerId)) && form.role !== 'owner'" x-cloak
                class="flex items-start gap-2.5 rounded-md bg-bad-50 px-3.5 py-3 text-sm text-bad-700" role="alert">
                <x-icon name="alert" :size="18" class="mt-0.5" />
                <span>Ini satu-satunya akun Owner. Tambahkan Owner lain terlebih dahulu sebelum mengubah perannya.</span>
            </div>
        </div>
        <footer class="modal-foot">
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'user-form')">Batal</x-button>
            <x-button type="submit" loading="saving" x-bind:disabled="editing && String(editing) === String({{ \Illuminate\Support\Js::from($lastOwnerId) }}) && form.role !== 'owner'"><span x-text="editing ? 'Simpan perubahan' : 'Buat akun'"></span></x-button>
        </footer>
    </form>
</x-modal>
@endpush
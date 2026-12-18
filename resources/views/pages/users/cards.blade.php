{{-- resources/views/pages/users/cards.blade.php --}}
{{--
    $cards : {id, uid, name, role, active, last_used_at}
    $filter, $cardCounts, $roleCounts dikirim oleh RfidCardController.
--}}
@extends('layouts.app')
@section('title', 'Kartu RFID')
@section('section', 'User management')

@section('content')
@php
$__missing = array_values(array_diff(['cards'], array_keys(get_defined_vars())));
$cards ??= collect();
@endphp

<x-dev-missing :vars="$__missing" />

<div
    x-data="{
        registering: @js(request()->boolean('baru') || $errors->any()),
        form: {
            uid: @js(old('uid', '')),
            name: @js(old('name', '')),
            number: @js(old('member_number', '')),
            expires: '',
            role: @js(old('role', 'teknisi')),
            template: 'teknisi'
        },
        photoPreview: '',
        numberError: '',
        previewCard: null,
        previewSide: 'front',

        async openRegistration(uid = '') {
            this.registering = true;

            if (uid) {
                this.form.uid = uid;
            }

            this.numberError = '';

            if (this.form.number) {
                return;
            }

            try {
                const csrfToken = document.querySelector('meta[name=csrf-token]')?.content ?? '';

                const response = await fetch(@js(route('ajax.rfid.member-number')), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                });

                const data = await response.json();

                if (!response.ok || !data.member_number) {
                    throw new Error(data.message || 'Nomor anggota gagal dibuat.');
                }

                this.form.number = data.member_number;
            } catch (error) {
                this.numberError = error instanceof Error
                    ? error.message
                    : 'Nomor anggota gagal dibuat.';
            }
        },

        choosePhoto(event) {
            const file = event.target.files?.[0];

            if (!file) {
                return;
            }

            if (this.photoPreview) {
                URL.revokeObjectURL(this.photoPreview);
            }

            this.photoPreview = URL.createObjectURL(file);
        },

        memberBarcodeValue(numberValue, nameValue) {
            const number = String(numberValue ?? '').trim().toUpperCase();
            const name = String(nameValue ?? '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toUpperCase()
                .replace(/[^A-Z0-9]/g, '');

            return number && name ? `${number}|${name}` : '';
        },

        memberBarcode() {
            return this.memberBarcodeValue(this.form.number, this.form.name);
        },

        previewBarcode() {
            return this.previewCard
                ? this.memberBarcodeValue(this.previewCard.member_number, this.previewCard.name)
                : '';
        }
    }"
    x-init="registering && !form.number && openRegistration()"
    x-on:keydown.escape.window="previewCard ? previewCard = null : registering = false"
    x-on:card-preview.window="previewCard = $event.detail; previewSide = 'front'">
    <div x-show="!registering" x-cloak>
        <x-page-header
            title="Kartu RFID"
            description="Kartu yang terdaftar langsung bisa dipakai di pintu. Setiap kartu punya ID card yang bisa dicetak ulang kapan saja.">
            <x-slot:actions>
                <a href="{{ route('card-templates.index') }}" class="btn btn-secondary">
                    <x-icon name="id-card" :size="18" />
                    Template ID Card
                </a>
                <x-button icon="plus" x-on:click="openRegistration()">
                    Daftarkan kartu
                </x-button>
            </x-slot:actions>
        </x-page-header>

        <div class="mb-3 flex flex-col gap-3 rounded-xl border border-warn-50 bg-warn-50 px-4 py-3 text-sm text-ink-900 sm:flex-row sm:items-center sm:justify-between" role="status">
            <div class="flex items-center gap-2.5">
                <x-icon name="rfid" :size="18" class="shrink-0" />
                <p>
                    <strong>Kartu belum terdaftar baru saja di-tap di reader pintu gudang:</strong>
                    <span class="font-bold">4F A1 09 C2</span>, pukul 09.41.
                </p>
            </div>

            <x-button
                variant="secondary"
                size="sm"
                class="shrink-0"
                x-on:click="form.uid = '4FA109C2'; registering = true">
                Daftarkan kartu ini
            </x-button>
        </div>

        <x-table
            :rows="$cards"
            empty-icon="id-card"
            empty-title="Belum ada kartu terdaftar"
            empty-text="Daftarkan kartu Admin dan Teknisi. Teknisi harus menunggu tap kartu Admin sebelum pintu dibuka.">
            <x-slot:toolbar>
                @php
                $roleFilters = ['admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'];
                if (($roleCounts['owner'] ?? 0) > 0) {
                $roleFilters = ['owner' => 'Owner'] + $roleFilters;
                }
                @endphp

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <nav class="flex flex-wrap items-center gap-1.5" aria-label="Filter kartu">
                        <a
                            href="{{ route('cards.index', ['filter' => 'all'] + request()->only('q')) }}"
                            @class([ 'btn btn-sm whitespace-nowrap' , 'btn-primary'=> $filter === 'all',
                            'btn-secondary' => $filter !== 'all',
                            ])
                            @if ($filter === 'all') aria-current="page" @endif
                            >
                            Semua <span class="num">· {{ $cardCounts['all'] }}</span>
                        </a>

                        @foreach ($roleFilters as $value => $label)
                        <a
                            href="{{ route('cards.index', ['filter' => $value] + request()->only('q')) }}"
                            @class([ 'btn btn-sm whitespace-nowrap' , 'btn-primary'=> $filter === $value,
                            'btn-secondary' => $filter !== $value,
                            ])
                            @if ($filter === $value) aria-current="page" @endif
                            >
                            {{ $label }} <span class="num">· {{ $roleCounts[$value] ?? 0 }}</span>
                        </a>
                        @endforeach

                        <a
                            href="{{ route('cards.index', ['filter' => 'blocked'] + request()->only('q')) }}"
                            @class([ 'btn btn-secondary btn-sm whitespace-nowrap text-bad-700' , 'border-bad-600'=> $filter === 'blocked',
                            ])
                            @if ($filter === 'blocked') aria-current="page" @endif
                            >
                            Diblokir <span class="num">· {{ $cardCounts['blocked'] }}</span>
                        </a>
                    </nav>

                    <form
                        method="GET"
                        action="{{ route('cards.index') }}"
                        class="relative w-full sm:w-48"
                        x-on:submit="$dispatch('table-loading', true)">
                        <input type="hidden" name="filter" value="{{ $filter }}">
                        <x-icon
                            name="search"
                            :size="18"
                            class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-400" />
                        <input
                            type="search"
                            name="q"
                            value="{{ request('q') }}"
                            placeholder="Cari nama atau UID"
                            class="input pl-9"
                            aria-label="Cari nama atau UID">
                        <button type="submit" class="sr-only">Cari</button>
                    </form>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Pemilik</th>
                    <th>UID kartu</th>
                    <th>Nomor anggota</th>
                    <th>Cara akses</th>
                    <th>Status</th>
                    <th>Terakhir dipakai</th>
                    <th class="w-px"><span class="sr-only">Aksi</span></th>
                </tr>
            </x-slot:head>

            @foreach ($cards as $card)
            @php
            $active = filter_var($card->active, FILTER_VALIDATE_BOOL);
            $initials = collect(preg_split('/\s+/', trim((string) $card->name)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_substr($part, 0, 1))
            ->implode('');
            @endphp

            <tr @class(['text-ink-500'=> ! $active])>
                <td>
                    <div class="flex items-center gap-2">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full bg-concrete-100 text-[10px] font-bold text-ink-700">
                            {{ $initials }}
                        </span>
                        <div class="min-w-0">
                            <span class="block truncate font-semibold text-ink-900">{{ $card->name }}</span>
                            <x-status-badge :status="$card->role" :icon="false" />
                        </div>
                    </div>
                </td>

                <td><x-cell.code :value="$card->uid" group /></td>

                <td>
                    <span class="block whitespace-nowrap font-mono text-xs font-semibold text-ink-900">
                        {{ $card->member_number ?? '—' }}
                    </span>
                    <span class="text-xs text-ink-500">Kartu {{ ucfirst($card->role) }}</span>
                </td>

                <td class="whitespace-nowrap text-sm">
                    {{ strtolower((string) $card->role) === 'teknisi' ? 'Perlu Tap Admin' : 'Langsung buka · verifikator' }}
                </td>

                <td>
                    @if ($active)
                    <x-status-badge status="success" :icon="false">Aktif</x-status-badge>
                    @else
                    <x-status-badge status="neutral">Diblokir</x-status-badge>
                    @endif
                </td>

                <td class="whitespace-nowrap text-sm">
                    @if ($card->last_used_at)
                    <time
                        datetime="{{ $card->last_used_at->toIso8601String() }}"
                        title="{{ $card->last_used_at->locale('id')->translatedFormat('d M Y, H:i') }}">
                        {{ $card->last_used_at->locale('id')->diffForHumans() }}
                    </time>
                    @else
                    <span class="text-ink-500">Belum pernah</span>
                    @endif
                </td>

                <td>
                    <div class="flex justify-end gap-1">
                        <button
                            type="button"
                            class="btn btn-ghost btn-icon"
                            aria-label="Lihat pratinjau kartu {{ $card->name }}"
                            x-on:click="$dispatch('card-preview', @js([
                                'name' => $card->name,
                                'role' => $card->role,
                                'member_number' => $card->member_number,
                            ]))">
                            <x-icon name="eye" :size="18" />
                        </button>
                        <button
                            type="button"
                            class="btn btn-ghost btn-icon"
                            aria-label="Ubah kartu {{ $card->name }}"
                            x-on:click="$dispatch('open-modal', {
                                        name: 'card-form',
                                        mode: 'edit',
                                        data: @js([
                                            'id' => $card->id,
                                            'uid' => $card->uid,
                                            'name' => $card->name,
                                            'role' => $card->role,
                                            'active' => $active
                                        ])
                                    })">
                            <x-icon name="edit" :size="18" />
                        </button>
                        <button
                            type="button"
                            class="btn btn-ghost btn-icon hover:bg-bad-50! hover:text-bad-700!"
                            aria-label="Hapus kartu {{ $card->name }}"
                            x-on:click="$dispatch('confirm-delete', {
                                        url: @js(route('cards.destroy', $card->id, false)),
                                        label: @js('Kartu ' . $card->name),
                                        note: 'Kartu langsung tidak bisa membuka pintu. Untuk menonaktifkan sementara, pilih Ubah lalu blokir kartu.'
                                    })">
                            <x-icon name="trash" :size="18" />
                        </button>
                    </div>
                </td>
            </tr>
            @endforeach
        </x-table>

        <div
            x-show="previewCard"
            x-cloak
            x-transition.opacity
            x-on:click.self="previewCard = null"
            class="fixed inset-0 z-[80] grid place-items-center overflow-y-auto bg-ink-950/70 p-4"
            role="presentation">
            <section
                class="panel w-full max-w-xl overflow-hidden"
                role="dialog"
                aria-modal="true"
                aria-labelledby="card-preview-title">
                <header class="flex items-center justify-between border-b border-concrete-100 px-4 py-3">
                    <div>
                        <h2 id="card-preview-title" class="font-semibold">Pratinjau ID card</h2>
                        <p class="text-sm text-ink-500" x-text="previewCard?.name"></p>
                    </div>
                    <button
                        type="button"
                        class="btn btn-ghost btn-icon"
                        aria-label="Tutup pratinjau kartu"
                        x-on:click="previewCard = null">
                        <x-icon name="x" :size="18" />
                    </button>
                </header>

                <div class="flex justify-center gap-2 border-b border-concrete-100 p-3">
                    <button
                        type="button"
                        class="btn btn-sm"
                        x-bind:class="previewSide === 'front' ? 'btn-primary' : 'btn-secondary'"
                        x-on:click="previewSide = 'front'">
                        Depan
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm"
                        x-bind:class="previewSide === 'back' ? 'btn-primary' : 'btn-secondary'"
                        x-on:click="previewSide = 'back'">
                        Belakang
                    </button>
                </div>

                <div class="grid min-h-[360px] place-items-center bg-concrete-50 p-5">
                    <article
                        x-show="previewSide === 'front'"
                        class="relative flex h-[300px] w-[190px] flex-col overflow-hidden rounded-xl border border-concrete-200 bg-white shadow-sm">
                        <div
                            class="h-[118px] w-full shrink-0 px-3.5 pt-3 text-left"
                            x-bind:class="{
                                'bg-[#c45a11] text-white': previewCard?.role === 'teknisi',
                                'bg-blue-700 text-white': previewCard?.role === 'noc',
                                'bg-brand-900 text-white': ['admin', 'owner'].includes(previewCard?.role)
                            }">
                            <div class="flex items-center gap-1.5 text-xs font-bold leading-tight">
                                <span class="grid size-4 place-items-center rounded bg-hazard-500 text-ink-900">
                                    <x-icon name="lock" :size="11" />
                                </span>
                                <span>Smart Gudang</span>
                            </div>
                            <p class="mt-0.5 truncate text-[10px] opacity-90">[NAMA SEKOLAH] · Lab TKJ</p>
                        </div>

                        <div class="relative flex flex-1 flex-col items-center bg-white px-3 pb-4 text-center">
                            <div class="-mt-11 mb-2 grid size-[84px] shrink-0 place-items-center overflow-hidden rounded-full border-4 border-white bg-[#e8eae6] shadow-xs">
                                <x-icon name="users" :size="30" class="text-ink-500" />
                            </div>
                            <strong class="w-full truncate text-[15px] font-bold leading-snug text-ink-900" x-text="previewCard?.name"></strong>
                            <span
                                class="mt-1.5 inline-block rounded-md px-3 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                x-bind:class="{
                                    'bg-out-600 text-white': previewCard?.role === 'teknisi',
                                    'bg-blue-700 text-white': previewCard?.role === 'noc',
                                    'bg-ink-800 text-white': ['admin', 'owner'].includes(previewCard?.role)
                                }"
                                x-text="previewCard?.role?.toUpperCase()"></span>
                            <span class="mt-2 block font-mono text-xs text-ink-600" x-text="previewCard?.member_number || '—'"></span>
                        </div>

                        <div class="h-2.5 w-full shrink-0" style="background: repeating-linear-gradient(135deg, #18181b 0 6px, #facc15 6px 12px)"></div>
                    </article>

                    <article
                        x-show="previewSide === 'back'"
                        class="flex h-[300px] w-[190px] flex-col justify-between overflow-hidden rounded-xl border border-concrete-200 bg-white p-3.5 shadow-sm">
                        <div class="space-y-2.5 text-left">
                            <div>
                                <p class="text-[11px] font-bold text-ink-900">Akses</p>
                                <p
                                    class="mt-0.5 text-[10px] leading-snug text-ink-600"
                                    x-text="previewCard?.role === 'admin' || previewCard?.role === 'owner'
                                        ? 'Kartu ini dapat membuka pintu gudang langsung.'
                                        : 'Pintu terbuka setelah tap kartu ini lalu tap kartu Admin.'"></p>
                            </div>
                            <div>
                                <p class="text-[11px] font-bold text-ink-900">Ketentuan</p>
                                <p class="mt-0.5 text-[10px] leading-snug text-ink-600">
                                    Kartu bersifat pribadi dan tidak boleh dipinjamkan. Bila hilang, segera lapor ke Admin agar kartu diblokir.
                                </p>
                            </div>
                        </div>

                        <div class="mt-auto flex flex-col items-center gap-1">
                            <div
                                x-qr-code="previewBarcode()"
                                class="grid size-[92px] place-items-center bg-white p-1"
                                role="img"
                                aria-label="QR code anggota"></div>
                            <span class="font-mono text-[10px] text-ink-700" x-text="previewCard?.member_number || '—'"></span>
                        </div>
                    </article>
                </div>
            </section>
        </div>
    </div>

    <section x-show="registering" x-cloak>
        <button
            type="button"
            class="mb-3 text-sm font-semibold text-ink-600"
            x-on:click="registering = false">
            ← Kartu RFID
        </button>

        <h1 class="page-title">Daftarkan kartu</h1>
        <p class="mb-5 text-sm text-ink-500">
            Tap kartu baru di reader, isi data pemilik, tambahkan foto. Kartu langsung aktif di pintu dan ID card siap dicetak.
        </p>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <form method="POST" action="{{ route('cards.store') }}" class="panel space-y-4 p-4">
                @csrf
                <input type="hidden" name="role" x-bind:value="form.role">
                <input type="hidden" name="active" value="1">
                <section>
                    <h2 class="mb-2 flex items-center gap-2 font-bold">
                        <span class="grid size-6 place-items-center rounded-full bg-brand-900 text-xs text-white">1</span>
                        Template ID card
                    </h2>
                    <div
                        x-data="rfidCapture({ endpoint: @js(route('ajax.rfid.pending', [], false)) })"
                        x-on:rfid-captured="form.uid = $event.detail"
                        x-on:close-modal.window="stop()"
                        class="flex items-center gap-2 rounded-lg bg-ok-50 p-3">
                        <x-icon name="rfid" :size="20" />
                        <input
                            x-model="form.uid"
                            name="uid"
                            required
                            maxlength="50"
                            class="input code min-w-0 flex-1"
                            placeholder="Tap kartu di reader"
                            aria-label="UID kartu">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            x-on:click="waiting ? stop() : start()"
                            x-text="waiting ? 'Batal' : 'Tap ulang'"></button>
                    </div>
                </section>

                <section class="space-y-3">
                    <h2 class="mb-2 flex items-center gap-2 font-bold">
                        <span class="grid size-6 place-items-center rounded-full bg-brand-900 text-xs text-white">2</span>
                        Template ID card
                    </h2>
                    <label class="block">
                        <span class="label">Nama lengkap</span>
                        <input x-model="form.name" name="name" required maxlength="80" class="input" placeholder="Nama Anggota">
                    </label>

                    <div class="grid grid-cols-2 gap-3">
                        <label>
                            <span class="label">Nomor anggota</span>
                            <input x-model="form.number" name="member_number" required class="input code" readonly>

                            <p
                                x-show="numberError"
                                x-text="numberError"
                                class="error-text">
                            </p>
                        </label>
                        <label>
                            <span class="label">Berlaku sampai</span>
                            <input x-model="form.expires" type="month" class="input">
                        </label>
                    </div>

                    <fieldset>
                        <legend class="label">Peran</legend>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach (['admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'] as $value => $label)
                            <button
                                type="button"
                                class="btn btn-sm"
                                x-on:click="form.role = '{{ $value }}'"
                                x-bind:class="form.role === '{{ $value }}' ? 'btn-primary' : 'btn-secondary'">
                                {{ $label }}
                            </button>
                            @endforeach
                        </div>
                        <p class="hint" x-text="form.role === 'teknisi'
                                ? 'Teknisi dan NOC: pintu terbuka setelah kartu ini di-tap lalu disusul tap kartu Admin.'
                                : 'Kartu ini dapat membuka pintu langsung.'"></p>
                    </fieldset>
                </section>

                <section>
                    <h2 class="mb-2 flex items-center gap-2 font-bold">
                        <span class="grid size-6 place-items-center rounded-full bg-brand-900 text-xs text-white">3</span>
                        Template ID card
                    </h2>
                    <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed border-concrete-300 p-3">
                        <template x-if="photoPreview">
                            <div
                                class="mx-auto overflow-hidden rounded-full border-4 border-white bg-concrete-100"
                                style="width:64px;height:64px;flex:0 0 64px">
                                <img
                                    x-show="photoPreview"
                                    x-bind:src="photoPreview"
                                    alt="Foto pemilik kartu"
                                    style="display:block;width:100%!important;height:100%!important;max-width:none!important;object-fit:cover;object-position:center;border-radius:50%">

                                <span
                                    x-show="!photoPreview"
                                    class="grid h-full w-full place-items-center">
                                    <x-icon name="users" />
                                </span>
                            </div>
                        </template>
                        <template x-if="!photoPreview">
                            <span class="grid size-12 place-items-center rounded-full bg-concrete-100">
                                <x-icon name="users" />
                            </span>
                        </template>
                        <span class="min-w-0 flex-1 text-sm">
                            <strong class="block">Seret foto ke sini</strong>
                            JPG atau PNG. Wajah otomatis dipusatkan di bingkai.
                        </span>
                        <input
                            type="file"
                            accept="image/*"
                            class="sr-only"
                            x-on:change="choosePhoto($event)">
                        <span class="btn btn-secondary btn-sm">Pilih file</span>
                    </label>
                </section>

                <section>
                    <h2 class="mb-2 flex items-center gap-2 font-bold">
                        <span class="grid size-6 place-items-center rounded-full bg-brand-900 text-xs text-white">4</span>
                        Template ID card
                    </h2>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['teknisi' => 'Kartu Teknisi', 'noc' => 'Kartu NOC', 'polos' => 'Polos'] as $value => $label)
                        <button
                            type="button"
                            class="rounded-lg border border-concrete-300 p-3 text-center text-xs font-semibold"
                            x-on:click="form.template = '{{ $value }}'"
                            x-bind:class="form.template === '{{ $value }}' && 'border-ink-900 ring-1 ring-ink-900'">
                            <span class="mx-auto mb-2 flex h-16 w-11 flex-col overflow-hidden rounded-md border border-concrete-300 bg-white">
                                <span
                                    @class([ 'h-6 w-full shrink-0' , 'bg-out-600'=> $value === 'teknisi',
                                    'bg-blue-600' => $value === 'noc',
                                    'bg-concrete-300' => $value === 'polos',
                                    ])
                                    ></span>
                                <span class="flex-1"></span>
                            </span>
                            {{ $label }}
                        </button>
                        @endforeach
                    </div>
                    <p class="hint">Template diunggah di menu Template ID Card. Template sesuai peran dipilih otomatis.</p>
                </section>

                <button type="submit" class="btn btn-primary w-full">
                    Simpan dan aktifkan kartu
                </button>
                <p class="text-center text-xs text-ink-500">
                    UID, nama, nomor anggota, peran, dan status aktif akan disimpan.
                </p>
            </form>

            <section class="panel p-4" x-data="{ flipped: false }">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-bold">Pratinjau ID card</h2>

                    <div class="flex gap-2">
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            x-on:click="flipped = !flipped"
                            x-bind:aria-pressed="flipped"
                            x-text="flipped ? 'Lihat depan' : 'Lihat belakang'"></button>
                        <button type="button" class="btn btn-secondary btn-sm" disabled>Unduh PNG</button>
                        <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
                            Cetak (CR80)
                        </button>
                    </div>
                </div>

                <div class="flex flex-col items-center">
                    <div class="print-area relative h-[300px] w-[190px]" style="perspective: 1000px">
                        <div
                            class="relative h-full w-full"
                            x-bind:style="flipped
                    ? 'transform-style: preserve-3d; transition: transform 650ms ease; transform: rotateY(180deg)'
                    : 'transform-style: preserve-3d; transition: transform 650ms ease; transform: rotateY(0deg)'">
                            {{-- Sisi depan --}}
                            <article
                                class="absolute inset-0 flex h-full w-full flex-col overflow-hidden rounded-xl border border-concrete-200 bg-white shadow-sm"
                                style="backface-visibility: hidden">
                                <div
                                    class="h-[118px] w-full shrink-0 px-3.5 pt-3 text-left"
                                    x-bind:class="{
                            'bg-[#c45a11] text-white': form.template === 'teknisi',
                            'bg-blue-700 text-white': form.template === 'noc',
                            'bg-concrete-400 text-ink-900': form.template === 'polos'
                        }">
                                    <div class="flex items-center gap-1.5 text-xs font-bold leading-tight">
                                        <span class="grid size-4 place-items-center rounded bg-amber-400 text-ink-900">
                                            <x-icon name="lock" :size="11" />
                                        </span>
                                        <span>Smart Gudang</span>
                                    </div>
                                    <p class="mt-0.5 truncate text-[10px] opacity-90">
                                        [NAMA SEKOLAH] · Lab TKJ
                                    </p>
                                </div>

                                <div class="relative flex flex-1 flex-col items-center bg-white px-3 pb-4 text-center">
                                    <div class="-mt-11 mb-2 grid size-[84px] shrink-0 place-items-center overflow-hidden rounded-full border-4 border-white bg-[#e8eae6] shadow-xs">
                                        <template x-if="photoPreview">
                                            <img
                                                x-bind:src="photoPreview"
                                                alt="Foto pemilik kartu"
                                                class="h-full w-full object-cover object-center">
                                        </template>
                                        <template x-if="!photoPreview">
                                            <x-icon name="users" :size="30" class="text-ink-500" />
                                        </template>
                                    </div>

                                    <strong
                                        class="w-full truncate text-[15px] font-bold leading-snug text-ink-900"
                                        x-text="form.name || 'Nama Anggota'"></strong>

                                    <span
                                        class="mt-1.5 inline-block rounded-md px-3 py-0.5 text-[10px] font-bold tracking-wider uppercase"
                                        x-bind:class="{
                                'bg-out-600 text-white': form.template === 'teknisi',
                                'bg-blue-700 text-white': form.template === 'noc',
                                'bg-ink-800 text-white': form.template === 'polos'
                            }"
                                        x-text="(form.role || 'teknisi').toUpperCase()"></span>

                                    <span
                                        class="mt-2 block font-mono text-xs text-ink-600"
                                        x-text="form.number || 'SG-2026-014'"></span>
                                </div>

                                <div
                                    class="h-2.5 w-full shrink-0"
                                    style="background: repeating-linear-gradient(135deg, #18181b 0 6px, #facc15 6px 12px)">
                                </div>
                            </article>

                            {{-- Sisi belakang --}}
                            <article
                                class="absolute inset-0 flex h-full w-full flex-col justify-between overflow-hidden rounded-xl border border-concrete-200 bg-white p-3.5 shadow-sm"
                                style="backface-visibility: hidden; transform: rotateY(180deg)">
                                <div class="space-y-2.5 text-left">
                                    <div>
                                        <p class="text-[11px] font-bold text-ink-900">Akses</p>
                                        <p class="mt-0.5 text-[10px] leading-snug text-ink-600">
                                            Gudang TKJ. Pintu terbuka setelah tap kartu ini lalu tap kartu Admin.
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-[11px] font-bold text-ink-900">Ketentuan</p>
                                        <p class="mt-0.5 text-[10px] leading-snug text-ink-600">
                                            Kartu bersifat pribadi dan tidak boleh dipinjamkan. Bila hilang, segera lapor ke Admin agar kartu diblokir.
                                        </p>
                                    </div>
                                </div>

                                <div class="mt-auto flex flex-col items-center gap-1">
                                    <div
                                        x-qr-code="memberBarcode()"
                                        class="grid size-[92px] place-items-center bg-white p-1"
                                        role="img"
                                        aria-label="QR code anggota"></div>
                                    <span class="font-mono text-[10px] text-ink-700" x-text="form.number || 'SG-2026-014'"></span>
                                </div>
                            </article>
                        </div>
                    </div>

                    <span
                        class="mt-2 text-xs text-ink-500"
                        x-text="flipped ? 'Belakang' : 'Depan'"></span>
                </div>

                <p class="mt-4 text-xs text-ink-500">
                    UID kartu sengaja tidak dicetak agar tidak mudah digandakan. QR code di belakang berisi nomor anggota.
                </p>
            </section>
        </div>
    </section>
</div>
@endsection

@push('modals')
<x-modal name="card-form" size="md">
    <form
        method="POST"
        x-bind:action="action"
        x-on:submit="guard($event)"
        x-data="crudForm({
                name: 'card-form',
                storeUrl: @js(route('cards.store', [], false)),
                updateUrl: @js(route('cards.update', '__ID__', false)),
                defaults: { uid: '', name: '', role: 'teknisi', active: true },
                old: @js(old() ?: null),
                reopen: @js($errors->any()),
            })"
        x-on:open-modal.window="open($event.detail)"
        x-on:rfid-captured="form.uid = $event.detail">
        @csrf
        <template x-if="editing">
            <input type="hidden" name="_method" value="PUT">
        </template>
        <input type="hidden" name="_editing" x-bind:value="editing ?? ''">

        <header class="modal-head">
            <h2 class="modal-title" x-text="editing ? 'Ubah kartu RFID' : 'Daftarkan kartu RFID'"></h2>
            <x-modal-close name="card-form" />
        </header>

        <div class="modal-body">
            <div
                x-data="rfidCapture({ endpoint: @js(route('ajax.rfid.pending', [], false)) })"
                x-on:close-modal.window="stop()">
                <x-field label="UID kartu" name="uid" required>
                    <div class="flex gap-2">
                        <input
                            id="uid"
                            name="uid"
                            x-model="form.uid"
                            required
                            autocomplete="off"
                            spellcheck="false"
                            x-on:input="form.uid = form.uid.toUpperCase().replace(/[^0-9A-F]/g, '')"
                            x-on:keydown.enter.prevent="$refs.owner.focus()"
                            class="input code h-11 min-w-0 flex-1 text-base tracking-wider uppercase placeholder:font-sans placeholder:normal-case placeholder:tracking-normal @error('uid') input-error @enderror"
                            placeholder="Tap kartu atau ketik UID">
                        <button
                            type="button"
                            class="btn btn-scan h-11 shrink-0"
                            x-on:click="waiting ? stop() : start()">
                            <span x-show="!waiting"><x-icon name="rfid" :size="18" /></span>
                            <span x-show="waiting" class="spinner" x-cloak></span>
                            <span x-text="waiting ? 'Batal' : 'Tunggu tap kartu'"></span>
                        </button>
                    </div>
                </x-field>
                <div
                    x-show="waiting"
                    x-cloak
                    class="mt-2 flex items-center gap-3 rounded-md bg-hazard-300/25 px-3 py-2.5 text-sm"
                    role="status">
                    <span class="relative flex size-3">
                        <span class="absolute inset-0 animate-ping rounded-full bg-hazard-500"></span>
                        <span class="relative size-3 rounded-full bg-hazard-500"></span>
                    </span>
                    <span>
                        Tempelkan kartu baru ke reader pintu gudang. Menunggu
                        <b class="num" x-text="remaining"></b> detik.
                    </span>
                </div>
                <p
                    class="hint"
                    x-show="!waiting && form.uid"
                    x-text="'Format tampilan: ' + (form.uid.match(/.{1,2}/g) ?? []).join(' ')"></p>
            </div>

            <x-field label="Nama pemilik kartu" name="name" required>
                <input
                    id="name"
                    name="name"
                    x-model="form.name"
                    x-ref="owner"
                    required
                    maxlength="80"
                    class="input @error('name') input-error @enderror"
                    placeholder="Nama Anggota">
            </x-field>

            <fieldset>
                <legend class="label">Peran <span class="text-bad-600" aria-hidden="true">*</span></legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach (['owner' => 'Owner', 'admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'] as $v => $l)
                    <label
                        class="flex h-10 cursor-pointer items-center justify-center rounded-md border text-[15px] font-semibold transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-in-600"
                        x-bind:class="form.role === '{{ $v }}'
                                    ? 'border-ink-900 bg-ink-900 text-white'
                                    : 'border-concrete-300 bg-white hover:border-ink-300'">
                        <input type="radio" name="role" value="{{ $v }}" x-model="form.role" class="sr-only">
                        {{ $l }}
                    </label>
                    @endforeach
                </div>
                <p
                    class="hint"
                    x-text="form.role === 'teknisi'
                            ? 'Pintu menunggu tap kartu Admin selama 30 detik setelah kartu Teknisi di-tap.'
                            : 'Kartu ini dapat membuka pintu langsung.'"></p>
                @error('role')<p class="error-text">{{ $message }}</p>@enderror
            </fieldset>

            <label class="flex items-center justify-between gap-4 rounded-md border border-concrete-300 px-3.5 py-3">
                <span>
                    <span class="block font-semibold">Kartu aktif</span>
                    <span class="block text-sm text-ink-500">
                        Matikan untuk memblokir kartu hilang tanpa menghapus riwayatnya.
                    </span>
                </span>
                <input type="hidden" name="active" value="0">
                <input type="checkbox" name="active" value="1" x-model="form.active" class="check size-5">
            </label>
        </div>

        <footer class="modal-foot">
            <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'card-form')">Batal</x-button>
            <x-button type="submit" loading="saving">
                <span x-text="editing ? 'Simpan perubahan' : 'Daftarkan kartu'"></span>
            </x-button>
        </footer>
    </form>
</x-modal>
@endpush
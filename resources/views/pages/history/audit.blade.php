{{-- $audits: {id, at, user, role, module, action, description, ip} --}}
@extends('layouts.app')
@section('title', 'Audit log')
@section('section', 'History')

@section('content')
    @php
        $actionLabels = [
            'create' => 'Tambah data',
            'update' => 'Ubah data',
            'delete' => 'Hapus data',
            'scan' => 'Scan barang',
            'return' => 'Pengembalian',
            'login' => 'Login',
            'logout' => 'Logout',
            'register' => 'Pendaftaran akun',
            'verify' => 'Verifikasi',
            'export' => 'Ekspor data',
            'door' => 'Aktivitas pintu',
            'forced_open' => 'Pintu dibuka paksa',
            'other' => 'Aktivitas sistem',
        ];
    @endphp

    <x-page-header
        title="Audit log"
        description="Catatan perubahan data, peminjaman, pengembalian, ekspor, dan aktivitas Smart Lock.">
        <x-slot:actions>
            <x-button
                href="{{ route('history.audit.export', array_merge(request()->query(), ['format' => 'xlsx'])) }}"
                variant="secondary"
                icon="download">
                Ekspor Excel
            </x-button>
        </x-slot:actions>
    </x-page-header>

    <x-role-gate :allow="['owner', 'admin']" title="Audit log khusus Owner dan Admin"
                 text="Catatan aktivitas bersifat baca-saja. Data perangkat Smart Lock tetap tercatat bersama aktivitas pengguna.">
        <x-table :rows="$audits" caption="Audit log sistem" scroll empty-icon="shield"
                 empty-title="Audit log masih kosong"
                 empty-text="Perubahan data dan aktivitas sistem akan tercatat di sini.">
            <x-slot:toolbar>
                <form method="GET" action="{{ route('history.audit') }}"
                      class="flex flex-wrap items-center gap-2">
                    <label class="relative min-w-[220px] flex-1 sm:max-w-sm">
                        <span class="sr-only">Cari aksi, nama, atau IP</span>
                        <x-icon name="search" :size="18"
                                class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-400" />
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                               placeholder="Cari aksi, nama, atau IP"
                               class="input pl-9">
                    </label>

                    <select name="module" class="input w-auto" aria-label="Modul"
                            x-on:change="$el.form.requestSubmit()">
                        <option value="">Semua modul</option>
                        @foreach ($modules as $module)
                            <option value="{{ $module }}" @selected(($filters['module'] ?? null) === $module)>
                                {{ $module }}
                            </option>
                        @endforeach
                    </select>

                    <select name="action" class="input w-auto" aria-label="Aksi"
                            x-on:change="$el.form.requestSubmit()">
                        <option value="">Semua aksi</option>
                        @foreach ($actionLabels as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['action'] ?? null) === $key)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>

                    <select name="user" class="input w-auto" aria-label="Pengguna"
                            x-on:change="$el.form.requestSubmit()">
                        <option value="">Semua pengguna</option>
                        @foreach ($users as $user)
                            <option value="{{ $user }}" @selected(($filters['user'] ?? null) === $user)>
                                {{ $user }}
                            </option>
                        @endforeach
                    </select>

                    <label class="sr-only" for="audit-date">Filter tanggal</label>
                    <input id="audit-date" type="date" name="date" value="{{ $filters['date'] ?? '' }}"
                           class="input w-auto" aria-label="Tanggal"
                           x-on:change="$el.form.requestSubmit()">
                </form>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Modul</th>
                    <th>Aksi &amp; keterangan</th>
                    <th>Alamat IP</th>
                </tr>
            </x-slot:head>

            @foreach ($audits as $audit)
                @php
                    $label = $actionLabels[$audit->action] ?? ucfirst(str_replace('_', ' ', $audit->action));
                    $isSecurity = $audit->action === 'forced_open';
                    $dotColor = $isSecurity
                        ? 'bg-red-600'
                        : ($audit->action === 'door' ? 'bg-amber-500' : 'bg-concrete-300');
                @endphp

                <tr @class([
                    'bg-red-50 hover:bg-red-100/70' => $isSecurity,
                    'hover:bg-concrete-50' => ! $isSecurity,
                ])>
                    <td class="whitespace-nowrap">
                        <div class="flex items-center gap-2">
                            <span class="size-1.5 shrink-0 rounded-full {{ $dotColor }}"></span>
                            @php
                                $at = \Illuminate\Support\Carbon::parse($audit->at);
                                $timeLabel = $at->isToday()
                                    ? $at->format('H.i')
                                    : $at->format('d/m/Y H.i');
                            @endphp
                            <time datetime="{{ $at->toIso8601String() }}"
                                  title="{{ $at->translatedFormat('d F Y, H.i') }}"
                                  class="num whitespace-nowrap">
                                {{ $timeLabel }}
                            </time>
                        </div>
                    </td>
                    <td><x-cell.person :name="$audit->user" :role="$audit->role" /></td>
                    <td class="whitespace-nowrap">
                        <span class="badge badge-neutral">{{ $audit->module }}</span>
                    </td>
                    <td class="min-w-[280px]">
                        <div @class([
                            'font-semibold' => true,
                            'text-red-700' => $isSecurity,
                            'text-ink-900' => ! $isSecurity,
                        ])>
                            {{ $label }}
                        </div>
                        @if (filled($audit->description))
                            <div class="mt-0.5 text-xs text-ink-500">{{ $audit->description }}</div>
                        @endif
                    </td>
                    <td><x-cell.code :value="$audit->ip ?? '-'" class="text-ink-500" /></td>
                </tr>
            @endforeach

            <x-slot:footer>
                <div class="flex flex-1 flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-4 text-xs text-ink-500">
                        <span class="flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full bg-red-600"></span> Keamanan
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full bg-amber-500"></span> Smart Lock
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span class="size-1.5 rounded-full bg-concrete-300"></span> Aktivitas sistem
                        </span>
                    </div>
                    <span class="text-xs text-ink-500">Log audit tidak dapat diubah atau dihapus.</span>
                </div>
            </x-slot:footer>
        </x-table>
    </x-role-gate>
@endsection

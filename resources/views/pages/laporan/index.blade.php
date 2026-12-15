{{--
    $categories : {id, name}
    $report     : ['stok' => koleksi, 'mutasi' => koleksi, 'absensi' => koleksi, 'akses' => koleksi]
                  (pratinjau, cukup 10–20 baris pertama per bagian; file ekspor berisi data lengkap)
    Ekspor      : GET route('laporan.export') — parameter filter + format=pdf|xlsx, sections[]=...,
                  dan khusus PDF: orientation, paper, signature (lihat docs/kontrak-payload.md)

    Tata letak v1.3:
    ┌ Filter periode & data ────────────────────────┬ Ekspor (sticky) ──────┐
    ├ Pratinjau (tab + tabel scroll) ───────────────┤ format → isi → opsi   │
    │                                               │ [ Unduh ] terlihat    │
    └───────────────────────────────────────────────┴───────────────────────┘
--}}
@extends('layouts.app')
@section('title', 'Laporan & analisis')
@section('section', 'Laporan & analisis')

@section('content')
@php
// Pengaman: bila controller lupa mengirim variabel, halaman tetap tampil dengan data kosong (bukan error 500)
$__missing = array_values(array_diff(['categories', 'report'], array_keys(get_defined_vars())));
$categories ??= collect();
$report ??= [];
foreach (['stok', 'mutasi', 'absensi', 'akses'] as $__k) { $report[$__k] ??= collect(); }
@endphp
<x-dev-missing :vars="$__missing" />
@php
// Tanggal dari URL bisa diketik sembarangan (?from=abc): selalu divalidasi sebelum dipakai
$safeDate = function ($v, $fallback) { try { return $v ? \Illuminate\Support\Carbon::parse($v)->toDateString() : $fallback; } catch (\Throwable) { return $fallback; } };
$from = $safeDate(request('from'), now()->startOfMonth()->toDateString());
$to = $safeDate(request('to'), now()->toDateString());
$sections = [
'stok' => 'Stok barang',
'mutasi' => 'Mutasi barang',
'absensi' => 'Absensi',
'akses' => 'Log akses pintu',
];
$loc = app()->getLocale();
$period = \Illuminate\Support\Carbon::parse($from)->locale($loc)->translatedFormat('d M Y') . ' sampai ' . \Illuminate\Support\Carbon::parse($to)->locale($loc)->translatedFormat('d M Y');
@endphp

<x-page-header title="Laporan" description="Atur periode, periksa pratinjau, lalu unduh sebagai PDF atau Excel." />

<x-role-gate :allow="['owner', 'admin']" title="Laporan khusus Owner dan Admin"
    text="Laporan memuat data absensi dan akses pintu semua orang. Minta Admin atau Owner bila Anda membutuhkan salinannya.">



    @php
    $dashboard ??= [];
    $summary = $dashboard['summary'] ?? [];
    @endphp

    <div class="space-y-4">
        <section class="panel grid gap-x-5 gap-y-3 p-4 md:grid-cols-[minmax(290px,0.85fr)_minmax(0,1.55fr)] md:items-start">
            <div>
                <p class="label mb-2">Tampilkan per</p>
                <div
                    x-data="{ periodType: 'range' }"
                    class="grid grid-cols-[0.8fr_1.6fr_0.8fr_0.8fr] gap-1 rounded-lg bg-concrete-100 p-1">
                    <button
                        type="button"
                        class="btn btn-sm min-w-0 whitespace-nowrap px-1.5"
                        x-bind:class="periodType === 'daily' ? 'btn-primary' : 'btn-ghost'"
                        x-bind:aria-pressed="periodType === 'daily'"
                        x-on:click="periodType = 'daily'">Harian</button>

                    <button
                        type="button"
                        class="btn btn-sm min-w-0 whitespace-nowrap px-1.5"
                        x-bind:class="periodType === 'range' ? 'btn-primary' : 'btn-ghost'"
                        x-bind:aria-pressed="periodType === 'range'"
                        x-on:click="periodType = 'range'">Rentang tanggal</button>

                    <button
                        type="button"
                        class="btn btn-sm min-w-0 whitespace-nowrap px-1.5"
                        x-bind:class="periodType === 'monthly' ? 'btn-primary' : 'btn-ghost'"
                        x-bind:aria-pressed="periodType === 'monthly'"
                        x-on:click="periodType = 'monthly'">Bulanan</button>

                    <button
                        type="button"
                        class="btn btn-sm min-w-0 whitespace-nowrap px-1.5"
                        x-bind:class="periodType === 'yearly' ? 'btn-primary' : 'btn-ghost'"
                        x-bind:aria-pressed="periodType === 'yearly'"
                        x-on:click="periodType = 'yearly'">Tahunan</button>
                </div>
            </div>

            <div>
                <p class="label mb-2">Tanggal awal s.d. tanggal akhir</p>
                <div class="flex flex-wrap items-center gap-2">
                    <input type="date" value="2026-11-24" class="input w-[145px]" aria-label="Tanggal awal">
                    <span class="text-ink-500">s.d.</span>
                    <input type="date" value="2026-12-07" class="input w-[145px]" aria-label="Tanggal akhir">
                    <div x-data="{ days: 14 }" class="flex items-center gap-1">
                        @foreach ([7, 14, 30] as $duration)
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            x-bind:class="days === {{ $duration }} ? 'bg-concrete-100' : ''"
                            x-bind:aria-pressed="days === {{ $duration }}"
                            x-on:click="days = {{ $duration }}">
                            {{ $duration }} hari
                        </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="md:col-start-1">
                <label for="report-category" class="label mb-2 block">Kategori</label>
                <select id="report-category" class="input w-50">
                    <option>Semua kategori</option>
                    @foreach ($categories as $category)
                    <option>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="panel p-4">
                <p class="flex items-center gap-1.5 text-sm text-ink-500">
                    <span class="size-2 shrink-0 bg-blue-600"></span>
                    Barang masuk
                </p>
                <p class="num mt-1 text-2xl font-bold text-blue-700">{{ $summary['incoming'] ?? 0 }}</p>
                <p class="text-xs text-ink-500">unit, semua kategori</p>
            </article>

            <article class="panel p-4">
                <p class="flex items-center gap-1.5 text-sm text-ink-500">
                    <span class="size-2 shrink-0 bg-orange-600"></span>
                    Barang keluar
                </p>
                <p class="num mt-1 text-2xl font-bold text-orange-600">{{ $summary['outgoing'] ?? 0 }}</p>
                <p class="text-xs text-ink-500">periode terpilih</p>
            </article>

            <article class="panel p-4">
                <p class="flex items-center gap-1.5 text-sm text-ink-500">
                    <span class="size-2 shrink-0 bg-ink-900"></span>
                    Selisih stok
                </p>
                <p class="num mt-1 text-2xl font-bold text-ink-900">
                    +{{ $summary['difference'] ?? 0 }}
                </p>
                <p class="text-xs text-ink-500">stok bertambah</p>
            </article>

            <article class="panel p-4">
                <p class="flex items-center gap-1.5 text-sm text-ink-500">
                    <span class="size-2 shrink-0 bg-concrete-100"></span>
                    Peminjaman alat
                </p>
                <p class="num mt-1 text-2xl font-bold text-ink-900">{{ $summary['loans'] ?? 0 }}</p>
                <p class="text-xs text-ink-500">{{ $summary['pending_loans'] ?? 0 }} belum kembali</p>
            </article>
        </section>

        <section class="panel p-4">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 class="panel-title">Per hari, {{ $dashboard['period'] ?? '' }}</h2>
                <div class="flex gap-4 text-xs text-ink-500">
                    <span><span class="mr-1 inline-block size-2 rounded-sm bg-blue-600"></span>Masuk</span>
                    <span><span class="mr-1 inline-block size-2 rounded-sm bg-orange-500"></span>Keluar</span>
                </div>
            </div>

            <div class="grid grid-cols-14 gap-1 border-b border-concrete-200 pb-2"
                role="img" aria-label="Grafik barang masuk dan barang keluar per hari">
                @foreach (($dashboard['chart'] ?? []) as $point)
                <div class="min-w-0 text-center">
                    <div class="relative h-32">
                        <div class="absolute inset-x-0 top-1/2 border-t border-ink-400"></div>

                        <span class="absolute bottom-1/2 left-1/2 w-2 -translate-x-2 rounded-t bg-blue-600"
                            style="height: {{ min($point['incoming'] * 4, 60) }}px"></span>

                        <span class="absolute top-1/2 left-1/2 w-2 translate-x-0 rounded-b bg-orange-500"
                            style="height: {{ min($point['outgoing'] * 4, 60) }}px"></span>
                    </div>
                    <span class="num text-[10px] text-ink-500">{{ $point['day'] }}</span>
                </div>
                @endforeach
            </div>

            <p class="mt-3 text-xs text-ink-500">
                Grafik menampilkan jumlah barang masuk dan keluar selama periode laporan.
            </p>
        </section>

        <section class="grid gap-4 lg:grid-cols-[1.35fr_1fr]">
            <div class="panel overflow-hidden">
                <header class="panel-head">
                    <h2 class="panel-title">Per kategori</h2>
                </header>

                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Kategori</th>
                                <th class="text-right">Masuk</th>
                                <th class="text-right">Keluar</th>
                                <th class="text-right">Selisih</th>
                                <th>Paling sering keluar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (($dashboard['categories'] ?? []) as $category)
                            <tr>
                                <td class="font-semibold">{{ $category['name'] }}</td>
                                <td class="num text-right text-blue-700">{{ $category['incoming'] }}</td>
                                <td class="num text-right text-orange-600">{{ $category['outgoing'] }}</td>
                                <td class="num text-right font-semibold">
                                    {{ $category['difference'] > 0 ? '+' : '' }}{{ $category['difference'] }}
                                </td>
                                <td>{{ $category['popular'] }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <aside class="panel flex flex-col justify-between bg-ink-900 p-5 text-white">
                <div>
                    <h2 class="font-display text-lg font-semibold">Unduh laporan</h2>
                    <p class="mt-1 text-sm text-white/70">
                        {{ $dashboard['period'] ?? '' }} · semua kategori
                    </p>
                    <p class="mt-4 text-sm">Isi laporan</p>

                    <div class="mt-2 space-y-2 text-sm">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" class="check accent-hazard-500" checked>
                            Barang masuk &amp; keluar
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" class="check accent-hazard-500" checked> Stok per kategori
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" class="check accent-hazard-500" checked> Peminjaman
                        </label>
                        <label class="flex items-center gap-2 text-white/60">
                            <input type="checkbox" class="check accent-hazard-500"> Log akses pintu
                        </label>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-2">
                    <x-button type="button" variant="scan">Unduh PDF</x-button>
                    <x-button
                        type="button"
                        variant="ghost"
                        icon="download"
                        class="border border-concrete-300 bg-transparent text-white hover:bg-white/10">
                        Unduh Excel
                    </x-button>
                </div>
            </aside>
        </section>
    </div>

</x-role-gate>
@endsection
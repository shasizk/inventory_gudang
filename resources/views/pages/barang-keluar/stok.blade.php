{{--
    $stocks  : {id, name, category, total_in, total_out, stock, min_stock, unit, last_out_at?}
    $summary : ['all' => n, 'aman' => n, 'menipis' => n, 'habis' => n]
    Filter status dikirim sebagai ?status=aman|menipis|habis
    Ubah batas minimum (Owner/Admin): PUT route('stok.update', id) dengan field min_stock
--}}
@extends('layouts.app')
@section('title', 'Stok barang')
@section('section', 'Gudang')

@section('content')
    @php
        // Pengaman: bila controller lupa mengirim variabel, halaman tetap tampil dengan data kosong (bukan error 500)
        $__missing = array_values(array_diff(['stocks', 'summary'], array_keys(get_defined_vars())));
        $stocks ??= collect();
        $summary ??= [];
        $canEditMin = ($canManage ?? false) && Route::has('stok.update');
    @endphp
    <x-dev-missing :vars="$__missing" />
    <x-page-header title="Stok barang" description="Sisa stok = total masuk dikurangi total keluar. Status dihitung otomatis dari batas minimum setiap barang." />

    {{-- Aturan status ditulis jelas agar semua orang membaca stok dengan cara yang sama --}}
    <section class="panel mb-5 p-[22px]" aria-labelledby="aturan-title">
        <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
            <h2 id="aturan-title" class="panel-title">Kapan barang disebut aman, menipis, atau habis</h2>
            <p class="text-sm text-ink-500">Batas minimum diatur per barang{{ $canEditMin ? ' di tabel bawah' : ' oleh Owner atau Admin' }}.</p>
        </div>

        {{-- Skala: 0 | 1 … batas minimum | di atas batas --}}
        <div class="relative mt-6 flex h-2.5 gap-0.5" aria-hidden="true">
            <span class="w-[7%] rounded-l-full bg-bad-500"></span>
            <span class="w-[38%] bg-warn-500"></span>
            <span class="flex-1 rounded-r-full bg-ok-500"></span>
            <span class="absolute -top-2 bottom-[-6px] left-[45%] w-0.5 bg-ink-900"></span>
            <span class="absolute -top-6 left-[45%] -translate-x-1/2 rounded bg-ink-900 px-1.5 py-0.5 text-[11px] leading-none font-semibold whitespace-nowrap text-white">batas minimum</span>
        </div>

        <div class="mt-4 grid gap-3 md:grid-cols-3">
            <div class="rounded-[10px] bg-bad-50 p-3.5 text-bad-700">
                <p class="flex items-center gap-1.5 font-bold"><x-icon name="x" :size="17" /> Habis</p>
                <p class="mt-1 text-sm text-ink-900"><b>Sisa 0.</b> Scan keluar ditolak dan barang muncul di Perlu tindakan.</p>
            </div>
            <div class="rounded-[10px] bg-warn-50 p-3.5 text-warn-700">
                <p class="flex items-center gap-1.5 font-bold"><x-icon name="alert" :size="17" /> Menipis</p>
                <p class="mt-1 text-sm text-ink-900"><b>Sisa 1 sampai batas minimum.</b> Masih bisa keluar, tapi Owner diingatkan untuk mengisi ulang.</p>
            </div>
            <div class="rounded-[10px] bg-ok-50 p-3.5 text-ok-700">
                <p class="flex items-center gap-1.5 font-bold"><x-icon name="check" :size="17" /> Aman</p>
                <p class="mt-1 text-sm text-ink-900"><b>Sisa di atas batas minimum.</b> Tidak perlu tindakan.</p>
            </div>
        </div>
        <p class="mt-3 text-sm text-ink-500">Contoh: Kabel UTP Cat6 dengan batas minimum 5 roll. Sisa 0 = Habis, sisa 1 s.d. 5 = Menipis, sisa 6 ke atas = Aman.</p>
    </section>

    @php
        $chips = [
            '' => ['Semua', (int) ($summary['all'] ?? 0), 'border-brand-900 bg-brand-900 text-white'],
            'aman' => ['Aman', (int) ($summary['aman'] ?? 0), 'border-ok-500 bg-ok-50 text-ok-700'],
            'menipis' => ['Menipis', (int) ($summary['menipis'] ?? 0), 'border-warn-500 bg-warn-50 text-warn-700'],
            'habis' => ['Habis', (int) ($summary['habis'] ?? 0), 'border-bad-500 bg-bad-50 text-bad-700'],
        ];
        $current = request('status', '');
    @endphp

    <x-table :rows="$stocks" caption="Daftar stok barang" empty-icon="boxes"
             empty-title="Belum ada stok tercatat" empty-text="Stok muncul setelah Owner mencatat barang masuk pertama.">
        <x-slot:toolbar>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <nav class="flex flex-wrap gap-1.5" aria-label="Filter kondisi stok">
                    @foreach ($chips as $key => [$label, $count, $activeClass])
                        <a href="{{ request()->fullUrlWithQuery(['status' => $key ?: null, 'page' => null]) }}"
                           @class([
                               'inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-sm font-semibold transition-colors',
                               $activeClass => $current === $key,
                               'border-concrete-300 bg-white text-ink-700 hover:border-ink-300' => $current !== $key,
                           ])
                           @if ($current === $key) aria-current="true" @endif>
                            {{ $label }} <span class="num opacity-80">· {{ $count }}</span>
                        </a>
                    @endforeach
                </nav>
                <x-filter-bar placeholder="Cari nama atau kategori barang" class="w-full sm:w-auto">
                    @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
                </x-filter-bar>
            </div>
        </x-slot:toolbar>
        <x-slot:head>
            <tr>
                <th>Barang</th>
                <th class="text-right">Sisa</th>
                <th class="min-w-[180px]">Posisi terhadap batas</th>
                <th>Batas minimum</th>
                <th>Status</th>
                <th>Terakhir keluar</th>
            </tr>
        </x-slot:head>

        @foreach ($stocks as $s)
            @php
                // Selalu dijadikan angka: PDO/MySQL bisa mengirim "0" (teks) yang membuat === 0 bernilai salah
                $qty = (int) $s->stock;
                $min = (int) ($s->min_stock ?? 0);
                $unit = $s->unit ?: 'unit';
                $state = $qty <= 0 ? 'habis' : ($qty <= $min ? 'menipis' : 'aman');
                // Skala batang: cukup lebar untuk menampilkan batas minimum dan sisa stok
                $scale = max(1, $min * 3, $qty);
                $lastOut = isset($s->last_out_at) && $s->last_out_at ? \Illuminate\Support\Carbon::parse($s->last_out_at) : null;
            @endphp
            <tr>
                <td>
                    <div class="min-w-0">
                        <x-cell.text :value="$s->name" max="34ch" strong />
                        <span class="block text-[13px] text-ink-500">{{ $s->category ?: '-' }}</span>
                    </div>
                </td>
                <td class="text-right whitespace-nowrap">
                    <span><span class="num font-display text-[22px] font-bold" style="font-stretch: 112%">{{ $qty }}</span>
                    <span class="text-[13px] text-ink-500">{{ $unit }}</span></span>
                </td>
                <td>
                    <div data-stretch>
                    <div class="relative h-2 rounded-full bg-concrete-100" role="img"
                         aria-label="Sisa {{ $qty }} dari batas minimum {{ $min }} {{ $unit }}">
                        <div @class(['h-full rounded-full', 'bg-ok-500' => $state === 'aman', 'bg-warn-500' => $state === 'menipis'])
                             style="width: {{ round($qty / $scale * 100, 1) }}%"></div>
                        @if ($min > 0)
                            <span class="absolute -top-1 -bottom-1 w-0.5 rounded bg-ink-900" style="left: {{ round($min / $scale * 100, 1) }}%" title="Batas minimum {{ $min }} {{ $unit }}"></span>
                        @endif
                    </div>
                    <span class="mt-1 block text-[12px] text-ink-500">
                        @if ($state === 'aman') {{ $qty - $min }} {{ $unit }} di atas batas
                        @elseif ($state === 'menipis') kurang {{ $min - $qty + 1 }} {{ $unit }} agar aman
                        @else perlu diisi ulang
                        @endif
                    </span>
                    </div>
                </td>
                <td>
                    @if ($canEditMin)
                        <form method="POST" action="{{ route('stok.update') }}" class="flex items-center gap-1.5"
                              x-data="{ v: {{ $min }}, orig: {{ $min }} }">
                            @csrf @method('PUT')
                            <label class="flex h-9 w-[104px] items-center rounded-lg border border-concrete-300 bg-white pr-2 focus-within:border-brand-900 focus-within:ring-[3px] focus-within:ring-brand-100">
                                <span class="sr-only">Batas minimum {{ $s->name }}</span>
                                <input type="number" name="min_stock" min="0" max="100000" step="1" required x-model.number="v"
                                       class="num h-full w-full min-w-0 rounded-lg bg-transparent pl-2.5 text-sm focus:outline-none">
                                <input type="hidden" name="category_id" value="{{ $s->category_id }}">
                                <input type="hidden" name="item_name" value="{{ $s->name }}">
                                <span class="text-[13px] text-ink-500">{{ $unit }}</span>
                            </label>
                            <button type="submit" class="btn btn-primary btn-sm px-2.5" x-show="v !== orig" x-cloak>Simpan</button>
                        </form>
                    @else
                        <span class="num">{{ $min }} {{ $unit }}</span>
                    @endif
                </td>
                <td><x-status-badge :status="$state" /></td>
                <td class="text-sm whitespace-nowrap text-ink-500">
                    @if ($lastOut)
                        <time datetime="{{ $lastOut->toIso8601String() }}" title="{{ $lastOut->translatedFormat('d M Y H.i') }}">{{ $lastOut->locale('id')->diffForHumans() }}</time>
                    @else
                        –
                    @endif
                </td>
            </tr>
        @endforeach

        <x-slot:footer>Barang berstatus Menipis dan Habis juga tampil di Ringkasan bagian Perlu tindakan.</x-slot:footer>
    </x-table>
@endsection

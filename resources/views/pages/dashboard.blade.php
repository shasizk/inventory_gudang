{{--
    Ringkasan (desain A). Variabel dari controller:
    $stats        : ['stock_total','sku','in_today','out_today','low_stock','people_inside']
    $lowStock     : koleksi {name, category, stock, min_stock, unit?}  (stok habis + di bawah minimum)
    $stockSummary : (opsional) ['aman' => int, 'menipis' => int, 'habis' => int]
    $topOut       : (opsional) koleksi {name, qty, unit}  barang paling sering keluar 14 hari terakhir, urut terbesar
    $loans        : (opsional, menu Peminjaman) ['total','di_rak','dipinjam','terlambat']
    $overdueLoans : (opsional, menu Peminjaman) koleksi {tool, borrower, late}  mis. late = "lewat 1 hari"
    Grafik arus barang  : GET ajax.stats.circulation?range=14d  → {labels:[], in:[], out:[]}
    Aktivitas terbaru   : GET ajax.activity.latest
--}}
@extends('layouts.app')
@section('title', 'Ringkasan')
@section('section', 'Ringkasan')

@section('content')
    @php
        // Pengaman: bila controller lupa mengirim variabel wajib, halaman tetap tampil (bukan error 500)
        $__missing = array_values(array_diff(['stats', 'lowStock'], array_keys(get_defined_vars())));
        $stats ??= [];
        $lowStock = collect($lowStock ?? []);
        $topOut = collect($topOut ?? []);
        $overdueLoans = collect($overdueLoans ?? []);
        $loans ??= null;
        $stockSummary ??= null;
        $stockItems = collect($stocks ?? []);
        $purchaseItems = $stockItems
            ->filter(fn ($item) => (int) $item->min_stock > 0 && (int) $item->stock <= (int) $item->min_stock)
            ->sortBy(fn ($item) => (int) $item->stock / max(1, (int) $item->min_stock))
            ->values();
        $purchaseUnits = (int) $purchaseItems->sum(
            fn ($item) => max(0, (int) $item->min_stock - (int) $item->stock)
        );
        $unconfiguredEmptyItems = $stockItems->filter(
            fn ($item) => (int) $item->stock <= 0 && (int) $item->min_stock <= 0
        );
        $amanStockItems = $stockItems->filter(
            fn ($item) => (int) $item->stock > (int) $item->min_stock
        )->values();
        $menipisStockItems = $stockItems->filter(
            fn ($item) =>
                (int) $item->stock > 0
                && (int) $item->stock <= (int) $item->min_stock
        )->values();
        $habisStockItems = $stockItems->filter(
            fn ($item) => (int) $item->stock <= 0
        )->values();
    @endphp
    <x-dev-missing :vars="$__missing" />
    @php
        $n = fn ($k) => (int) ($stats[$k] ?? 0); // angka dari DB bisa berupa teks "54"
        $fmt = fn ($v) => number_format((int) $v, 0, ',', '.');
        $emptyItems = $lowStock->filter(fn ($i) => (int) $i->stock <= 0)->values();
        $thinItems = $lowStock->filter(fn ($i) => (int) $i->stock > 0)->values();
        $unitOf = fn ($i) => $i->unit ?? 'unit';
        $role = $currentRole ?? 'guest';
        $hasLoans = Route::has('peminjaman.index');

        // Tindakan cepat sesuai peran
        $actions = array_values(array_filter(match ($role) {
            'owner' => [['Scan barang masuk', 'scan', route('barang-masuk.index') . '#scan', 'scan'], $hasLoans ? ['Pinjamkan alat', 'tool', route('peminjaman.index'), 'secondary'] : null, ['Daftarkan kartu', 'id-card', route('cards.index', ['baru' => 1]), 'secondary']],
            'admin' => [['Scan barang keluar', 'scan', route('barang-keluar.index') . '#scan', 'scan'], $hasLoans ? ['Pinjamkan alat', 'tool', route('peminjaman.index'), 'secondary'] : null, ['Daftarkan kartu', 'id-card', route('cards.index', ['baru' => 1]), 'secondary']],
            default => [],
        }));

        // Daftar "Perlu tindakan" dari server (stok & peminjaman). Kejadian pintu ditambahkan langsung oleh Alpine.
        $restockUrl = $role === 'owner' ? route('barang-masuk.index') : route('stok.index', ['status' => 'habis']);
        $tasks = [];
        if ($overdueLoans->isNotEmpty()) {
            $tasks[] = [
                'tone' => 'bad', 'icon' => 'tool',
                'title' => $overdueLoans->count() . ' alat belum kembali melewati batas waktu',
                'text' => $overdueLoans->take(3)->map(fn ($l) => "{$l->tool} · {$l->borrower}, {$l->late}")->join('  ·  '),
                'cta' => 'Buka peminjaman', 'href' => $hasLoans ? route('peminjaman.index') : null,
            ];
        }
        if ($emptyItems->count() === 1) {
            $item = $emptyItems->first();
            $tasks[] = [
                'tone' => 'bad', 'icon' => 'box',
                'title' => "{$item->name} habis",
                'text' => trim(($item->category ? $item->category . '. ' : '') . 'Batas minimum ' . (int) $item->min_stock . ' ' . $unitOf($item) . '.'),
                'cta' => $role === 'owner' ? 'Catat barang masuk' : 'Lihat stok', 'href' => $restockUrl,
            ];
        } elseif ($emptyItems->count() > 1) {
            $tasks[] = [
                'tone' => 'bad', 'icon' => 'box',
                'title' => $emptyItems->count() . ' barang habis',
                'text' => $emptyItems->take(3)->pluck('name')->join(' · ') . ($emptyItems->count() > 3 ? ' · …' : ''),
                'cta' => $role === 'owner' ? 'Catat barang masuk' : 'Lihat stok', 'href' => $restockUrl,
            ];
        }
        if ($thinItems->isNotEmpty()) {
            $tasks[] = [
                'tone' => 'warn', 'icon' => 'alert',
                'title' => $thinItems->count() . ' barang menipis',
                'text' => $thinItems->take(3)->map(fn ($i) => "{$i->name} (" . (int) $i->stock . ' ' . $unitOf($i) . ')')->join(' · ') . ($thinItems->count() > 3 ? ' · …' : ''),
                'cta' => 'Lihat stok', 'href' => route('stok.index', ['status' => 'menipis']),
            ];
        }
        $toneIcon = ['bad' => 'bg-bad-50 text-bad-700', 'warn' => 'bg-warn-50 text-warn-700'];
    @endphp

    {{-- Pembuka --}}
    <section class="mb-5 flex flex-wrap items-end justify-between gap-x-8 gap-y-4" aria-labelledby="page-title"
             x-data="{ now: new Date(), init() { setInterval(() => (this.now = new Date()), 30000) },
                       get today() { return this.now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) + ' · pukul ' + this.now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) } }">
        <div class="min-w-0">
            <p class="text-sm font-medium text-ink-500" x-text="today">{{ now()->translatedFormat('l, j F Y') }}</p>
            <h1 id="page-title" class="page-title mt-1">Ringkasan hari ini</h1>
        </div>
        @if ($actions)
            <nav class="flex w-full flex-wrap gap-2 sm:w-auto" aria-label="Tindakan cepat">
                @foreach ($actions as [$label, $icon, $href, $variant])
                    <a href="{{ $href }}" @class(['btn flex-1 sm:flex-none', 'btn-scan' => $variant === 'scan', 'btn-secondary' => $variant !== 'scan'])>
                        <x-icon :name="$icon" :size="18" /> {{ $label }}
                    </a>
                @endforeach
            </nav>
        @endif
    </section>

    <div class="space-y-5">
        {{-- 1. Perlu tindakan: hal mendesak lebih dulu --}}
        <section id="tindakan" class="panel scroll-mt-24" aria-labelledby="tindakan-title"
                 x-data="{ get doorTasks() {
                     return $store.door.doors.flatMap(d => {
                         if (d.forced_open) return [{ id: d.id + '-paksa', tone: 'bad', title: d.name + ' dibuka paksa', text: d.forced_open.message }];
                         if (!d.online) return [{ id: d.id + '-off', tone: 'bad', title: d.name + ' offline', text: (d.last_seen ? 'Perangkat pintu tidak mengirim data sejak ' + $store.door.seen(d) + '.' : 'Perangkat pintu belum pernah mengirim data.') + ' Periksa daya dan Wi-Fi perangkat.' }];
                         if (d.pending) return [{ id: d.id + '-ver', tone: 'pending', door: d, title: d.pending.technician + ' (' + d.pending.role + ') menunggu verifikasi di ' + d.name, text: 'Tempelkan kartu Admin di reader pintu. Tindakan ini di pintu, bukan di layar.' }];
                         return [];
                     });
                 } }">
            <header class="panel-head">
                <h2 id="tindakan-title" class="panel-title flex items-center gap-2.5">
                    Perlu tindakan
                    <span class="grid h-6 min-w-6 place-items-center rounded-full bg-brand-900 px-1.5 font-sans text-[13px] text-white"
                          x-text="doorTasks.length + {{ count($tasks) }}">{{ count($tasks) }}</span>
                </h2>
                <p class="text-sm text-ink-500">Urut dari yang paling mendesak</p>
            </header>
            <ul class="divide-y divide-concrete-100">
                {{-- Kejadian pintu (langsung dari perangkat) --}}
                <template x-for="t in doorTasks" :key="t.id">
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-[22px] py-3.5"
                        x-bind:class="t.tone === 'pending' ? 'bg-warn-50' : 'bg-bad-50'">
                        <template x-if="t.door">
                            <span class="grid size-11 shrink-0 place-items-center rounded-full border-[3px] border-hazard-500 bg-white font-code text-sm font-semibold"
                                  x-text="$store.door.remaining(t.door)"></span>
                        </template>
                        <template x-if="!t.door">
                            <span class="status-tile bg-bad-500 text-white"><x-icon name="alert" /></span>
                        </template>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold" x-text="t.title"></p>
                            <p class="text-sm text-ink-700" x-text="t.text"></p>
                        </div>
                        <span class="badge badge-pending hidden h-7 px-2.5 sm:inline-flex" x-show="t.door">Langkah 2 dari 3</span>
                    </li>
                </template>
                @foreach ($tasks as $t)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-[22px] py-3.5">
                        <span class="status-tile {{ $toneIcon[$t['tone']] }}"><x-icon :name="$t['icon']" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold">{{ $t['title'] }}</p>
                            <p class="truncate text-sm text-ink-500">{{ $t['text'] }}</p>
                        </div>
                        @if ($t['href'])
                            <a href="{{ $t['href'] }}" class="btn btn-secondary btn-sm">{{ $t['cta'] }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div x-show="!doorTasks.length" x-cloak>
                @if (! $tasks)
                    <p class="flex items-center gap-3 px-[22px] py-5 text-ink-700">
                        <span class="status-tile bg-ok-50 text-ok-700"><x-icon name="check" /></span>
                        <span><span class="block font-semibold text-ink-900">Tidak ada yang perlu ditindaklanjuti</span>Pintu terhubung, stok di atas minimum.</span>
                    </p>
                @endif
            </div>
        </section>

        {{-- 2. Pintu + angka hari ini --}}
        <div class="grid gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
            <x-door-status />

            <section class="panel grid grid-cols-2 content-start self-start" aria-label="Angka hari ini">
                @php
                    $figures = [
                        ['Barang masuk hari ini', $fmt($n('in_today')), 'unit tercatat', 'text-in-600', 'arrow-in'],
                        ['Barang keluar hari ini', $fmt($n('out_today')), 'unit hasil scan', 'text-out-600', 'arrow-out'],
                        ['Total stok di gudang', $fmt($n('stock_total')), $n('sku') . ' jenis barang', 'text-ink-900', 'boxes'],
                        ['Di dalam ruangan', $n('people_inside'), 'orang, menurut tap kartu', 'text-ink-900', 'users'],
                    ];
                @endphp
                @foreach ($figures as $i => [$label, $value, $note, $color, $icon])
                    <div @class(['border-concrete-100 p-[22px]', 'border-r' => $i % 2 === 0, 'border-b' => $i < 2])>
                        <p class="flex items-center gap-1.5 text-sm font-medium text-ink-500"><x-icon :name="$icon" :size="16" /> {{ $label }}</p>
                        <p class="num mt-2 font-display text-[40px] leading-none font-bold {{ $color }}" style="font-stretch: 112%">{{ $value }}</p>
                        <p class="mt-1.5 text-[13px] text-ink-500">{{ $note }}</p>
                    </div>
                @endforeach
            </section>
        </div>

        {{-- 3. Arus barang 14 hari + paling sering keluar --}}
        <div class="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section class="panel" x-data="circulationChart({ endpoint: @js(route('ajax.stats.circulation')), range: '14d' })" aria-labelledby="chart-title">
                <header class="panel-head">
                    <h2 id="chart-title" class="panel-title">Arus barang, 14 hari terakhir</h2>
                    @if ($canManage && Route::has('laporan.index'))
                        <a href="{{ route('laporan.index') }}" class="text-sm font-semibold text-brand-900 underline underline-offset-2 hover:text-brand-700">Buka analisis lengkap</a>
                    @endif
                </header>
                <div class="px-[22px] pt-4 pb-5">
                    <dl class="flex flex-wrap gap-x-8 gap-y-2">
                        <div><dt class="flex items-center gap-1.5 text-sm text-ink-500"><span class="size-2.5 rounded-[3px] bg-in-600"></span>Masuk</dt><dd class="num font-display text-[28px] font-bold" style="font-stretch: 112%" x-text="loading || error ? '–' : totals.in.toLocaleString('id-ID')">–</dd></div>
                        <div><dt class="flex items-center gap-1.5 text-sm text-ink-500"><span class="size-2.5 rounded-[3px] bg-out-600"></span>Keluar</dt><dd class="num font-display text-[28px] font-bold" style="font-stretch: 112%" x-text="loading || error ? '–' : totals.out.toLocaleString('id-ID')">–</dd></div>
                        <div><dt class="text-sm text-ink-500">Selisih stok</dt><dd class="num font-display text-[28px] font-bold" style="font-stretch: 112%" x-text="loading || error ? '–' : signed(totals.net)">–</dd></div>
                    </dl>

                    <div class="relative mt-3">
                        <div x-show="!loading && !error && !empty" class="relative h-72">
                            <canvas x-ref="canvas" role="img"
                                    aria-label="Grafik barang masuk dan keluar per hari selama 14 hari terakhir"></canvas>
                        </div>
                        <div x-show="loading" class="flex h-72 items-end gap-3 px-5 pb-12" aria-hidden="true">
                            @foreach ([40, 65, 30, 80, 55, 70, 45, 60, 35, 75, 50, 66, 42, 58] as $h)
                                <div class="skeleton w-full rounded-t" style="height: {{ $h }}%"></div>
                            @endforeach
                        </div>
                        <div x-show="!loading && (error || empty)" x-cloak class="grid h-72 place-items-center rounded-[10px] bg-concrete-50 text-center">
                            <div class="px-6">
                                <p class="font-semibold" x-text="error ? 'Grafik belum dapat ditampilkan' : 'Belum ada pergerakan barang'"></p>
                                <p class="mt-1 text-sm text-ink-500" x-text="error ? error : 'Scan barang masuk atau keluar akan langsung terlihat di sini.'"></p>
                                <button type="button" class="btn btn-secondary btn-sm mt-3" x-show="error" x-on:click="load()">Muat ulang</button>
                            </div>
                        </div>
                    </div>
                    {{-- Data yang sama dalam bentuk tabel untuk pembaca layar --}}
                    <table class="sr-only">
                        <caption>Arus barang per hari</caption>
                        <thead><tr><th>Tanggal</th><th>Masuk</th><th>Keluar</th></tr></thead>
                        <tbody><template x-for="d in days"><tr><td x-text="d.label"></td><td x-text="d.in"></td><td x-text="d.out"></td></tr></template></tbody>
                    </table>
                </div>
            </section>

            <section class="panel" aria-labelledby="top-title">
                <header class="panel-head">
                    <div>
                        <h2 id="top-title" class="panel-title">Paling sering keluar</h2>
                        <p class="mt-0.5 text-sm text-ink-500">14 hari terakhir, dalam satuan masing-masing</p>
                    </div>
                </header>
                @if ($topOut->isEmpty())
                    <x-empty-state icon="arrow-out" title="Belum ada data" text="Daftar terisi setelah ada barang keluar." />
                @else
                    @php $topMax = max(1, (int) $topOut->max('qty')); @endphp
                    <ol class="space-y-4 px-[22px] py-5">
                        @foreach ($topOut->take(6) as $t)
                            <li>
                                <div class="flex items-baseline justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate">{{ $t->name }}</span>
                                    <span class="num shrink-0 font-semibold">{{ $fmt($t->qty) }} {{ $t->unit ?? 'unit' }}</span>
                                </div>
                                <div class="mt-1.5 h-2 rounded-full bg-concrete-100">
                                    <div class="h-full rounded-full bg-out-600" style="width: {{ round((int) $t->qty / $topMax * 100) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        @if (in_array($role, ['owner', 'admin'], true))
            {{-- Rekomendasi pengadaan memakai batas minimum yang sudah diatur, bukan perkiraan tanpa data. --}}
            <section class="panel" aria-labelledby="purchase-title">
                <header class="panel-head flex-wrap">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-warn-50 text-warn-700">
                            <x-icon name="boxes" :size="20" />
                        </span>
                        <div>
                            <h2 id="purchase-title" class="panel-title">Prioritas pengadaan</h2>
                            <p class="mt-0.5 text-sm text-ink-500">
                                Saran isi ulang agar stok kembali ke batas minimum yang ditetapkan.
                            </p>
                        </div>
                    </div>
                    <a href="{{ route('stok.index') }}" class="btn btn-secondary btn-sm">Tinjau batas stok</a>
                </header>

                @if ($purchaseItems->isNotEmpty())
                    <div class="grid gap-3 border-b border-concrete-100 bg-concrete-50/70 px-[22px] py-4 sm:grid-cols-2">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">Jenis perlu pengadaan</p>
                            <p class="num mt-1 font-display text-2xl font-bold text-ink-900" style="font-stretch: 112%">
                                {{ $purchaseItems->count() }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">Perkiraan isi ulang minimum</p>
                            <p class="num mt-1 font-display text-2xl font-bold text-warn-700" style="font-stretch: 112%">
                                {{ $fmt($purchaseUnits) }} <span class="text-sm font-semibold">unit campuran</span>
                            </p>
                        </div>
                    </div>

                    <ol class="divide-y divide-concrete-100">
                        @foreach ($purchaseItems->take(5) as $item)
                            @php
                                $stockQty = (int) $item->stock;
                                $minimumQty = (int) $item->min_stock;
                                $addQty = max(0, $minimumQty - $stockQty);
                                $stockPercent = min(100, (int) round($stockQty / max(1, $minimumQty) * 100));
                                $isEmpty = $stockQty <= 0;
                            @endphp
                            <li class="grid gap-3 px-[22px] py-4 sm:grid-cols-[minmax(0,1.3fr)_minmax(180px,1fr)_auto] sm:items-center">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="truncate font-semibold text-ink-900">{{ $item->name }}</p>
                                        <span @class([
                                            'badge',
                                            'badge-bad' => $isEmpty,
                                            'badge-warn' => ! $isEmpty,
                                        ])>
                                            {{ $isEmpty ? 'Habis' : 'Menipis' }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 truncate text-sm text-ink-500">{{ $item->category ?: 'Tanpa kategori' }}</p>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-3 text-xs">
                                        <span class="text-ink-500">Stok saat ini</span>
                                        <span class="num font-semibold text-ink-900">
                                            {{ $fmt($stockQty) }} / {{ $fmt($minimumQty) }} {{ $unitOf($item) }}
                                        </span>
                                    </div>
                                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-concrete-100"
                                         role="img"
                                         aria-label="Stok {{ $stockQty }} dari batas minimum {{ $minimumQty }}">
                                        <div @class([
                                            'h-full rounded-full',
                                            'bg-bad-500' => $isEmpty,
                                            'bg-warn-500' => ! $isEmpty,
                                        ]) style="width: {{ $stockPercent }}%"></div>
                                    </div>
                                </div>

                                <p @class([
                                    'whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold sm:text-right',
                                    'bg-bad-50 text-bad-700' => $isEmpty,
                                    'bg-warn-50 text-warn-700' => ! $isEmpty,
                                ])>
                                    Tambah {{ $fmt($addQty) }} {{ $unitOf($item) }}
                                </p>
                            </li>
                        @endforeach
                    </ol>
                    @if ($purchaseItems->count() > 5)
                        <p class="border-t border-concrete-100 px-[22px] py-3 text-sm text-ink-500">
                            {{ $purchaseItems->count() - 5 }} jenis lainnya perlu ditinjau di halaman stok.
                        </p>
                    @endif
                    <p class="px-[22px] pb-4 text-xs text-ink-500">
                        Jumlah pengadaan hanya menutup kekurangan sampai batas minimum; sesuaikan dengan kebutuhan dan lead time supplier.
                    </p>
                @elseif ($unconfiguredEmptyItems->isNotEmpty())
                    <div class="flex flex-wrap items-center justify-between gap-3 px-[22px] py-5">
                        <p class="max-w-2xl text-sm text-ink-700">
                            {{ $unconfiguredEmptyItems->count() }} jenis barang habis tetapi batas minimumnya belum diatur.
                            Atur batas minimum agar saran jumlah pengadaan bisa dihitung.
                        </p>
                        <a href="{{ route('stok.index', ['status' => 'habis']) }}" class="btn btn-secondary btn-sm">
                            Atur batas minimum
                        </a>
                    </div>
                @else
                    <p class="flex items-center gap-3 px-[22px] py-5 text-sm text-ink-700">
                        <span class="status-tile bg-ok-50 text-ok-700"><x-icon name="check" /></span>
                        Semua stok yang memiliki batas minimum masih aman.
                    </p>
                @endif
            </section>
        @endif

        {{-- 4. Kondisi stok, peminjaman, aktivitas --}}
        <div @class(['grid gap-5', 'lg:grid-cols-2 xl:grid-cols-[1fr_1fr_1.35fr]' => $loans, 'lg:grid-cols-[1fr_1.4fr]' => ! $loans])>
            <section class="panel" aria-labelledby="kondisi-title">
                @php
                    $sum = $stockSummary ?? ['aman' => 0, 'menipis' => $thinItems->count(), 'habis' => $emptyItems->count()];
                    $totalSku = array_sum($sum);
                    $parts = [
                        ['aman', 'Aman', 'bg-ok-500', 'stok di atas minimum'],
                        ['menipis', 'Menipis', 'bg-warn-500', '1 sampai minimum'],
                        ['habis', 'Habis', 'bg-bad-500', 'stok 0'],
                    ];
                @endphp
                <header class="panel-head">
                    <div>
                        <h2 id="kondisi-title" class="panel-title">Kondisi stok</h2>
                        <p class="mt-0.5 text-sm text-ink-500">{{ $stockSummary ? $totalSku . ' jenis barang' : 'Data ringkasan belum dikirim server' }}</p>
                    </div>
                </header>
                <div class="px-[22px] py-5">
                    @if ($totalSku > 0)
                        <div class="flex h-3 gap-0.5 overflow-hidden rounded-full" role="img"
                             aria-label="{{ collect($parts)->map(fn ($p) => $p[1] . ' ' . ($sum[$p[0]] ?? 0))->join(', ') }}">
                            @foreach ($parts as [$key, $label, $bg])
                                @if (($sum[$key] ?? 0) > 0)
                                    <span class="{{ $bg }}" style="flex: {{ $sum[$key] }}"></span>
                                @endif
                            @endforeach
                        </div>
                    @endif
                    <ul class="mt-4 space-y-3">
    @foreach ($parts as [$key, $label, $bg, $hint])
        @php
            $itemsForStatus = match ($key) {
                'aman' => $amanStockItems,
                'menipis' => $menipisStockItems,
                'habis' => $habisStockItems,
            };
        @endphp

        <li>
            <a
                href="{{ route('stok.index', ['status' => $key]) }}"
                class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 -mx-2 hover:bg-concrete-50">

                <span class="size-2.5 rounded-full {{ $bg }}"></span>
                <span class="font-medium">{{ $label }}</span>
                <span class="text-sm text-ink-500">{{ $hint }}</span>
                <span class="num ml-auto font-semibold">{{ $sum[$key] ?? 0 }}</span>
            </a>

            @if ($itemsForStatus->isNotEmpty())
                <ul class="mt-1 ml-5 space-y-1 border-l border-concrete-200 pl-3">
                                    @foreach ($itemsForStatus->take(5) as $item)
                                        <li class="flex items-baseline justify-between gap-3 text-sm">
                                            <span class="min-w-0 truncate text-ink-700">
                                                {{ $item->name }}
                                            </span>
                                            <span class="num shrink-0 text-ink-500">
                                                {{ (int) $item->stock }} {{ $item->unit ?? 'unit' }}
                                            </span>
                                        </li>
                                    @endforeach

                                    @if ($itemsForStatus->count() > 5)
                                        <li class="text-xs text-ink-500">
                                            +{{ $itemsForStatus->count() - 5 }} barang lainnya
                                        </li>
                                    @endif
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
                </div>
            </section>

            @if ($loans)
                <section class="panel" aria-labelledby="pinjam-title">
                    <header class="panel-head">
                        <div>
                            <h2 id="pinjam-title" class="panel-title">Peminjaman alat</h2>
                            <p class="mt-0.5 text-sm text-ink-500">Dari {{ (int) ($loans['total'] ?? 0) }} alat yang terdaftar</p>
                        </div>
                    </header>
                    <div class="grid grid-cols-3 gap-2 px-[22px] py-5 text-center">
                        @foreach ([['di_rak', 'Di rak', 'bg-concrete-100 text-ink-900'], ['dipinjam', 'Dipinjam', 'bg-in-50 text-in-700'], ['terlambat', 'Terlambat', 'bg-bad-50 text-bad-700']] as [$k, $label, $cls])
                            <div class="rounded-[10px] px-2 py-3 {{ $cls }}">
                                <p class="num font-display text-[30px] leading-none font-bold" style="font-stretch: 112%">{{ (int) ($loans[$k] ?? 0) }}</p>
                                <p class="mt-1 text-sm font-medium">{{ $label }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="panel flex flex-col" x-data="liveFeed({ endpoint: @js(route('ajax.activity.latest')) })" aria-labelledby="feed-title">
                <header class="panel-head">
                    <div>
                        <h2 id="feed-title" class="panel-title">Aktivitas terbaru</h2>
                        <p class="mt-0.5 flex items-center gap-1.5 text-sm text-ink-500">
                            <span class="size-2 rounded-full" x-bind:class="paused ? 'bg-ink-300' : 'bg-ok-500 animate-pulse'"></span>
                            <span x-text="paused ? 'Pembaruan dijeda' : 'Langsung, tiap 5 detik'"></span>
                        </p>
                    </div>
                    <x-button variant="ghost" size="sm" x-on:click="paused = !paused" x-text="paused ? 'Lanjutkan' : 'Jeda'" />
                </header>
                <ul class="flex-1 divide-y divide-concrete-100" x-show="items.length" aria-live="polite">
                    <template x-for="item in items.slice(0, 6)" :key="item.id">
                        <li class="flex gap-3 px-[22px] py-3" x-bind:class="item.fresh && 'row-fresh'">
                            <span class="badge mt-0.5 h-fit w-16 justify-center" x-bind:class="meta(item).badge" x-text="meta(item).label"></span>
                            <p class="min-w-0 flex-1 text-sm leading-snug">
                                <span class="font-semibold" x-text="item.actor"></span>
                                <span class="text-ink-500" x-show="item.role" x-text="'(' + item.role + ')'"></span>
                                <span class="text-ink-700" x-text="item.detail"></span>
                            </p>
                            <span class="shrink-0 text-[13px] text-ink-500" x-text="when(item)"></span>
                        </li>
                    </template>
                </ul>
                <div x-show="loading" class="space-y-4 px-[22px] py-4" aria-hidden="true">
                    @for ($i = 0; $i < 4; $i++)
                        <div class="flex gap-3"><div class="skeleton h-5 w-14"></div><div class="flex-1 space-y-1.5"><div class="skeleton h-4 w-2/3"></div><div class="skeleton h-3.5 w-1/2"></div></div></div>
                    @endfor
                </div>
                <div x-show="!loading && !items.length" x-cloak class="flex-1">
                    <x-empty-state icon="history" title="Belum ada aktivitas" text="Tap kartu di pintu atau scan barang, aktivitasnya muncul di sini." />
                </div>
                <footer class="border-t border-concrete-100 px-[22px] py-3">
                    <a href="{{ $canManage ? route('history.audit') : route('history.door') }}" class="text-sm font-semibold text-brand-900 underline underline-offset-2 hover:text-brand-700">
                        {{ $canManage ? 'Lihat semua di audit log' : 'Lihat riwayat pintu' }}
                    </a>
                </footer>
            </section>
        </div>
    </div>
@endsection

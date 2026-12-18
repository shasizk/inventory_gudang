@extends('layouts.app')
@section('title', 'Laporan')
@section('section', 'Laporan')

@section('content')
<x-page-header title="Laporan" description="Ringkasan inventaris, peminjaman, absensi, dan akses pintu dari data tersimpan." />

<x-role-gate :allow="['owner', 'admin']" title="Laporan khusus Owner dan Admin"
    text="Laporan memuat data inventaris, absensi, dan akses pintu.">
    @php
        $from = $filters['from'];
        $to = $filters['to'];
        $categoryId = $filters['category'] ?? null;
        $type = $filters['type'] ?? 'barang';
        $summary = $dashboard['summary'];
        $reportUrl = fn ($reportType) => route('laporan.index', array_filter([
            'from' => $from,
            'to' => $to,
            'category' => $categoryId,
            'type' => $reportType,
        ], fn ($value) => $value !== null && $value !== ''));
    @endphp

    <div class="space-y-4">
        <nav class="flex flex-wrap gap-2" aria-label="Jenis laporan">
            <a href="{{ $reportUrl('barang') }}"
                @class(['btn', 'btn-primary' => $type !== 'pintu', 'btn-ghost' => $type === 'pintu'])>
                Laporan Riwayat Barang
            </a>
            <a href="{{ $reportUrl('pintu') }}"
                @class(['btn', 'btn-primary' => $type === 'pintu', 'btn-ghost' => $type !== 'pintu'])>
                Laporan Riwayat Pintu
            </a>
            <a href="{{ route('history.barang') }}" class="btn btn-ghost">
                Buka Daftar Riwayat Barang
            </a>
        </nav>

        <form id="report-filters" method="get" action="{{ route('laporan.index') }}"
            class="panel grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.2fr_auto] lg:items-end">
            <input type="hidden" name="type" value="{{ $type }}">
            <label class="block">
                <span class="label mb-1 block">Tanggal awal</span>
                <input type="date" name="from" value="{{ $from }}" class="input w-full">
            </label>
            <label class="block">
                <span class="label mb-1 block">Tanggal akhir</span>
                <input type="date" name="to" value="{{ $to }}" class="input w-full">
            </label>
            <label class="block">
                <span class="label mb-1 block">Kategori barang</span>
                <select name="category" class="input w-full">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $categoryId === (string) $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn btn-primary">Terapkan filter</button>
        </form>

        @if ($type === 'pintu')
            <section class="grid gap-3 sm:grid-cols-3">
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Log akses</p>
                    <p class="num mt-1 text-2xl font-bold">{{ $summary['door_logs'] }}</p>
                </article>
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Akses diizinkan</p>
                    <p class="num mt-1 text-2xl font-bold text-emerald-700">
                        {{ $report['akses']->where('result', 'granted')->count() }}
                    </p>
                </article>
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Akses ditolak</p>
                    <p class="num mt-1 text-2xl font-bold text-red-600">
                        {{ $report['akses']->where('result', 'denied')->count() }}
                    </p>
                </article>
            </section>

            <section class="panel overflow-hidden">
                <header class="panel-head"><h2 class="panel-title">Riwayat akses pintu · {{ $dashboard['period'] }}</h2></header>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead>
                            <tr><th>Waktu</th><th>Nama</th><th>Peran</th><th>Pintu</th><th>Arah</th><th>Hasil</th><th>Metode</th><th>Keterangan</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($report['akses'] as $row)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $row['date'] }}</td>
                                    <td>{{ $row['name'] }}</td>
                                    <td>{{ $row['role'] }}</td>
                                    <td>{{ $row['door'] }}</td>
                                    <td>{{ $row['direction'] }}</td>
                                    <td>{{ $row['result'] }}</td>
                                    <td>{{ $row['method'] }}</td>
                                    <td>{{ $row['reason'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="py-8 text-center text-ink-500">Tidak ada log pintu pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Barang masuk</p>
                    <p class="num mt-1 text-2xl font-bold text-blue-700">{{ number_format($summary['incoming']) }}</p>
                    <p class="text-xs text-ink-500">unit · periode terpilih</p>
                </article>
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Barang keluar</p>
                    <p class="num mt-1 text-2xl font-bold text-orange-600">{{ number_format($summary['outgoing']) }}</p>
                    <p class="text-xs text-ink-500">unit · periode terpilih</p>
                </article>
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Peminjaman</p>
                    <p class="num mt-1 text-2xl font-bold text-red-600">{{ number_format($summary['loans']) }}</p>
                    <p class="text-xs text-ink-500">{{ number_format($summary['pending_loans']) }} unit masih dipinjam</p>
                </article>
                <article class="panel p-4">
                    <p class="text-sm text-ink-500">Selisih pergerakan</p>
                    <p class="num mt-1 text-2xl font-bold text-emerald-700">
                        {{ $summary['difference'] > 0 ? '+' : '' }}{{ number_format($summary['difference']) }}
                    </p>
                    <p class="text-xs text-ink-500">masuk − keluar − pinjam + kembali</p>
                </article>
            </section>

            <section class="grid gap-4 xl:grid-cols-2" x-data="reportCharts(@js($dashboard['daily_chart']), @js($dashboard['monthly_chart']))">
                <article class="panel p-4">
                    <h2 class="panel-title mb-3">Per hari · {{ $dashboard['period'] }}</h2>
                    <div class="relative h-72"><canvas x-ref="daily" role="img" aria-label="Grafik barang masuk, keluar, pinjaman, dan stok per hari"></canvas></div>
                </article>
                <article class="panel p-4">
                    <h2 class="panel-title mb-3">Per bulan · {{ $dashboard['year'] }}</h2>
                    <div class="relative h-72"><canvas x-ref="monthly" role="img" aria-label="Grafik barang masuk, keluar, pinjaman, dan stok per bulan"></canvas></div>
                </article>
            </section>

            <section class="panel overflow-hidden">
                <header class="panel-head"><h2 class="panel-title">Stok per kategori</h2></header>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Kategori</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th><th class="text-right">Selisih</th><th class="text-right">Dipinjam</th><th class="text-right">Stok tersedia</th><th>Paling sering keluar</th></tr></thead>
                        <tbody>
                            @forelse ($report['stok'] as $row)
                                <tr>
                                    <td class="font-semibold">{{ $row['name'] }}</td>
                                    <td class="num text-right">{{ number_format($row['incoming']) }}</td>
                                    <td class="num text-right">{{ number_format($row['outgoing']) }}</td>
                                    <td class="num text-right">{{ $row['difference'] > 0 ? '+' : '' }}{{ number_format($row['difference']) }}</td>
                                    <td class="num text-right">{{ number_format($row['borrowed']) }}</td>
                                    <td class="num text-right font-semibold">{{ number_format($row['stock']) }}</td>
                                    <td>{{ $row['popular'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-8 text-center text-ink-500">Belum ada data kategori.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="grid gap-4 xl:grid-cols-2">
                <article class="panel overflow-hidden">
                    <header class="panel-head"><h2 class="panel-title">Aktivitas barang terbaru</h2></header>
                    <div class="max-h-[28rem] overflow-auto">
                        <table class="tbl">
                            <thead><tr><th>Waktu</th><th>Aktivitas</th><th>Barang</th><th>Serial</th><th>Jumlah</th><th>Pelaku / Petugas</th></tr></thead>
                            <tbody>
                                @forelse ($report['mutasi']->take(25) as $row)
                                    <tr>
                                        <td class="whitespace-nowrap">{{ $row['date'] }}</td><td>{{ $row['type'] }}</td><td>{{ $row['item'] }}</td>
                                        <td>{{ $row['serial'] }}</td><td class="num">{{ $row['qty'] }}</td><td>{{ $row['actor'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-8 text-center text-ink-500">Tidak ada aktivitas barang pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>
                <article class="panel overflow-hidden">
                    <header class="panel-head"><h2 class="panel-title">Peminjaman pada periode ini</h2></header>
                    <div class="max-h-[28rem] overflow-auto">
                        <table class="tbl">
                            <thead><tr><th>Tanggal</th><th>Peminjam</th><th>Barang</th><th>Jumlah</th><th>Status kembali</th></tr></thead>
                            <tbody>
                                @forelse ($report['peminjaman']->take(25) as $row)
                                    <tr>
                                        <td class="whitespace-nowrap">{{ $row['date'] }}</td><td>{{ $row['borrower'] }}</td><td>{{ $row['items'] }}</td>
                                        <td class="num">{{ $row['qty'] }}</td><td>{{ $row['returned_at'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="py-8 text-center text-ink-500">Tidak ada peminjaman pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>
            </section>
        @endif

        <aside class="panel grid gap-4 bg-ink-900 p-5 text-white lg:grid-cols-[1fr_auto] lg:items-center"
            x-data="reportExport({ endpoint: @js(route('laporan.export')), form: 'report-filters' })">
            <div>
                <h2 class="font-display text-lg font-semibold">Unduh laporan · {{ $dashboard['period'] }}</h2>
                <p class="mt-1 text-sm text-white/70">Pilih bagian yang akan disertakan. Data diambil langsung dari database.</p>
                <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                    @foreach ([
                        'mutasi' => 'Riwayat barang',
                        'stok' => 'Stok per kategori',
                        'peminjaman' => 'Peminjaman',
                        'absensi' => 'Absensi',
                        'akses' => 'Riwayat pintu',
                    ] as $section => $label)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" class="check accent-hazard-500" name="sections[]" value="{{ $section }}" form="report-filters" checked>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="flex gap-2">
                <button type="button" class="btn btn-scan" x-on:click="download('pdf')" x-bind:disabled="exporting">
                    <span x-text="exporting === 'pdf' ? 'Menyiapkan PDF…' : 'Unduh PDF'"></span>
                </button>
                <button type="button" class="btn btn-ghost border border-concrete-300 bg-transparent text-white hover:bg-white/10"
                    x-on:click="download('xlsx')" x-bind:disabled="exporting">
                    <span x-text="exporting === 'xlsx' ? 'Menyiapkan Excel…' : 'Unduh Excel'"></span>
                </button>
            </div>
        </aside>
    </div>
</x-role-gate>
@endsection

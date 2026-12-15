@php
    $role = $currentRole ?? 'guest';
    $all = ['owner', 'admin', 'teknisi', 'noc'];
    $managers = ['owner', 'admin'];
    // Desain A: menu dikelompokkan menurut pekerjaan, hak akses per item (aturan peran dari backend tetap sama).
    // [label, icon, nama route, pola routeIs, peran]. Item yang route-nya belum ada otomatis disembunyikan.
    $nav = [
        'Hari ini' => [
            ['Dashboard', 'home', 'dashboard', 'dashboard', $managers],
            ['Absensi Teknisi & NOC', 'clock', 'absensi.index', 'absensi.*', $all],
        ],
        'Gudang' => [
            ['Stok barang', 'boxes', 'stok.index', 'stok.*', $all],
            ['Barang masuk', 'arrow-in', 'barang-masuk.index', 'barang-masuk.*', ['owner']],
            ['Barang keluar', 'arrow-out', 'barang-keluar.index', 'barang-keluar.*', $all],
            ['Serial number', 'barcode', 'serial.index', 'serial.*', ['owner']],
            ['Kategori barang', 'tag', 'kategori.index', 'kategori.*', ['owner']],
        ],
        'Alat' => [
            ['Peminjaman alat', 'tool', 'peminjaman.index', 'peminjaman.*', ['owner', 'admin']],
        ],
        'Akses' => [
            ['Kartu RFID', 'rfid', 'cards.index', 'cards.*', $managers],
            ['Template ID card', 'id-card', 'card-templates.index', 'card-templates.*', $managers],
            ['Riwayat pintu', 'door', 'history.door', 'history.door', $managers],
            ['Akun web', 'users', 'users.index', 'users.*', $managers],
        ],
        'Analisis' => [
            ['Laporan & ekspor', 'chart', 'laporan.index', 'laporan.*', $managers],
            ['Riwayat barang', 'history', 'history.barang', 'history.barang', $managers],
        ],
        'Sistem' => [
            // Audit log berisi IP & aktivitas semua akun: khusus Owner/Admin
            ['Audit log', 'shield', 'history.audit', 'history.audit', $managers],
        ],
    ];
    $scanUrl = $role === 'owner' ? route('barang-masuk.index') . '#scan' : route('barang-keluar.index') . '#scan';
    $canScan = in_array($role, $all, true);
@endphp

{{-- Backdrop menu di HP --}}
<div x-show="nav" x-transition.opacity x-cloak class="fixed inset-0 z-40 bg-ink-950/55 lg:hidden" x-on:click="nav = false"></div>

<aside class="fixed inset-y-0 left-0 z-50 flex w-[262px] -translate-x-full flex-col bg-concrete-100 transition-transform duration-200 max-lg:shadow-2xl lg:sticky lg:top-16 lg:z-20 lg:h-[calc(100dvh-4rem)] lg:w-[250px] lg:shrink-0 lg:translate-x-0"
       x-bind:class="nav && 'max-lg:translate-x-0'"
       aria-label="Navigasi utama">

    {{-- Kepala menu hanya di HP (di layar lebar logo ada di bilah atas) --}}
    <div class="flex h-16 shrink-0 items-center gap-3 bg-brand-900 px-4 text-white lg:hidden">
        <span class="grid size-9 place-items-center rounded-[9px] bg-hazard-500 text-ink-950" aria-hidden="true">
            <x-icon name="lock" :size="19" />
        </span>
        <p class="min-w-0 flex-1 truncate font-display text-[17px] font-bold" style="font-stretch: 112%">{{ config('app.name', 'Smart Gudang') }}</p>
        <button type="button" class="grid size-9 place-items-center rounded-lg text-brand-200 hover:bg-white/10 hover:text-white" x-on:click="nav = false" aria-label="Tutup menu">
            <x-icon name="x" />
        </button>
    </div>

    {{-- Posisi scroll disimpan & item aktif selalu terlihat setelah pindah halaman --}}
    <nav class="sidebar-scroll flex-1 overflow-y-auto overscroll-contain px-3 pt-2 pb-4"
         x-data
         x-init="
            const nav = $el;
            try { nav.scrollTop = Number(sessionStorage.getItem('sidebar-scroll') || 0) } catch (e) {}
            const active = $el.querySelector('[aria-current=page]');
            if (active) {
                const a = active.getBoundingClientRect(), n = $el.getBoundingClientRect();
                if (a.top < n.top || a.bottom > n.bottom) nav.scrollTop += a.top - n.top - (n.height - a.height) / 2;
            }
         "
         x-on:scroll.debounce.150ms="(() => { try { sessionStorage.setItem('sidebar-scroll', $el.scrollTop) } catch (e) {} })()">
        @foreach ($nav as $group => $items)
            @php
                $visible = array_filter($items, fn ($i) => in_array($role, $i[4], true) && Route::has($i[2]));
            @endphp
            @continue(! $visible)
            <p class="nav-group">{{ $group }}</p>
            <ul class="space-y-0.5">
                @foreach ($visible as [$label, $icon, $routeName, $pattern])
                    <li>
                        <a href="{{ route($routeName) }}" class="nav-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>
                            <x-icon :name="$icon" :size="19" />
                            <span class="truncate">{{ $label }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>

    {{-- Pintasan scan untuk HP/tablet (di layar lebar kolom scan ada di bilah atas) --}}
    @if ($canScan)
        <div class="shrink-0 border-t border-concrete-300/70 p-3 md:hidden">
            <a href="{{ $scanUrl }}" class="btn btn-scan h-12 w-full">
                <x-icon name="scan" />
                {{ $role === 'owner' ? 'Scan barang masuk' : 'Scan barang keluar' }}
            </a>
        </div>
    @endif
</aside>

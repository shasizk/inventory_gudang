@php
    $user = auth()->user();
    $role = $currentRole ?? 'guest';
    $isDemo = config('app.ui_demo', app()->isLocal());
    $displayName = $user->name ?? $user->username ?? ($isDemo ? 'Dewi Lestari' : 'Pengguna');
    $initials = \Illuminate\Support\Str::of($displayName)->squish()->explode(' ')->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') ?: '?';
    $roleLabel = ['owner' => 'Owner', 'admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'][$role] ?? 'Belum masuk';
    // Scan global: Owner mencatat barang masuk, peran lain mencatat barang keluar
    $canScan = in_array($role, ['owner', 'admin', 'teknisi', 'noc'], true);
    $scanRoute = $role === 'owner' ? 'barang-masuk.index' : 'barang-keluar.index';
    $scanLabel = $role === 'owner' ? 'barang masuk' : 'barang keluar';
    $isAttendanceCapture = request()->routeIs('absensi.index') && in_array($role, ['teknisi', 'noc'], true);
@endphp
{{-- Desain A: bilah atas hijau tua selebar layar. Latar solid (tanpa blur) agar ringan di komputer lab. --}}
<header class="sticky top-0 z-30 bg-brand-900 text-white">
    <div class="flex h-16 items-center gap-3 px-3 sm:px-5">
        <button type="button" class="grid size-10 place-items-center rounded-lg text-brand-200 hover:bg-white/10 hover:text-white lg:hidden" x-on:click="nav = true" aria-label="Buka menu">
            <x-icon name="menu" />
        </button>

        {{-- Logo: lebarnya sama dengan menu samping agar kolom rapi --}}
        <a href="{{ Route::has('dashboard') && in_array($role, ['owner', 'admin'], true) ? route('dashboard') : route('barang-keluar.index') }}"
           class="flex min-w-0 shrink-0 items-center gap-2.5 lg:w-[226px]">
            <span class="grid size-9 place-items-center rounded-[9px] bg-hazard-500 text-ink-950" aria-hidden="true">
                <x-icon name="lock" :size="19" />
            </span>
            <span class="hidden min-w-0 leading-tight sm:block">
                <span class="block truncate font-display text-[17px] font-bold" style="font-stretch: 112%">{{ config('app.name', 'Smart Gudang') }}</span>
                <span class="block truncate text-xs text-brand-300">Inventory Karlink</span>
            </span>
        </a>

        {{-- Scan global: ketik/scan kode lalu Enter → langsung ke halaman catat barang dengan kode terisi --}}
        @if ($canScan)
            <form method="GET" action="{{ route($scanRoute) }}" class="hidden max-w-[460px] flex-1 md:flex" role="search"
                  x-data="{ code: '' }" x-on:submit="if (!code.trim()) { $event.preventDefault(); $refs.code.focus() }">
                <label for="global-scan" class="sr-only">Scan atau ketik kode barang untuk {{ $scanLabel }}</label>
                <div class="flex h-11 w-full items-center gap-2 rounded-[10px] bg-brand-800 pr-1.5 pl-3 ring-1 ring-white/10 focus-within:ring-2 focus-within:ring-hazard-500">
                    <x-icon name="scan" :size="19" class="text-hazard-500" />
                    <input id="global-scan" name="scan" x-ref="code" x-model="code" autocomplete="off" spellcheck="false"
                           class="h-full min-w-0 flex-1 bg-transparent text-[15px] text-white placeholder:text-brand-300 focus:outline-none"
                           placeholder="Scan / ketik SN atau kode barang…">
                    <kbd class="hidden rounded border border-white/15 px-1.5 font-code text-[11px] text-brand-300 xl:inline">Enter</kbd>
                    <a href="{{ route($scanRoute, ['mode' => 'kamera']) }}#scan" class="inline-flex h-8 items-center gap-1.5 rounded-[7px] bg-hazard-500 px-2.5 text-[13px] font-bold text-ink-950 hover:bg-hazard-300" title="Scan QR pakai kamera laptop/HP">
                        <x-icon name="camera" :size="16" /> <span class="hidden lg:inline">Kamera</span>
                    </a>
                </div>
            </form>
        @endif

        <div class="ml-auto flex items-center gap-1.5 sm:gap-2">
            {{-- Status pintu (data dari $store.door, polling ke backend) --}}
            <div class="flex items-center gap-2" x-data>
                <template x-if="!$store.door.doors.length">
                    <span class="skeleton h-9 w-36 rounded-full opacity-20" aria-hidden="true"></span>
                </template>
                <template x-for="d in $store.door.doors" :key="d.id">
                    <a href="{{ in_array($role, ['owner', 'admin'], true) ? route('dashboard') . '#door-title' : '#' }}"
                       class="inline-flex h-9 items-center gap-2 rounded-full px-3 text-[13px] font-semibold ring-1"
                       x-bind:class="d.forced_open ? 'bg-bad-600 ring-bad-500 text-white' : (d.pending ? 'bg-hazard-500 ring-hazard-500 text-ink-950' : 'bg-white/8 ring-white/15 text-white')"
                       x-bind:title="d.name + ': ' + $store.door.stateLabel(d)">
                        <span class="size-2.5 rounded-full"
                              x-bind:class="!d.online ? 'bg-bad-500' : (d.forced_open ? 'bg-white' : (d.pending ? 'bg-ink-950' : 'bg-ok-500 shadow-[0_0_0_3px_rgb(30_142_78/0.3)]'))"></span>
                        <span x-text="d.short ?? d.name"></span>
                        <span class="hidden opacity-80 xl:inline" x-text="'· ' + $store.door.stateLabel(d)"></span>
                    </a>
                </template>
                <span x-show="$store.door.error && $store.door.doors.length" x-cloak class="badge badge-warn hidden sm:inline-flex" title="Data status pintu mungkin tidak terbaru">Tertunda</span>
            </div>

            @if ($isDemo)
                {{-- Hanya di mode demo: uji tampilan per peran tanpa ganti akun --}}
                <label class="hidden items-center gap-2 text-sm text-brand-200 2xl:flex">
                    <span>Lihat sebagai</span>
                    <select class="h-9 rounded-lg border-0 bg-brand-800 py-0 pr-8 pl-2.5 text-sm text-white ring-1 ring-white/15"
                            x-data x-on:change="const u = new URL(location.href); u.searchParams.set('as', $event.target.value); location.href = u">
                        @foreach (['owner' => 'Owner', 'admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'] as $value => $label)
                            <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endif

            {{-- Lonceng: jumlah verifikasi pintu yang menunggu (hanya Owner/Admin yang bisa menindaklanjuti) --}}
            @if (in_array($role, ['owner', 'admin'], true))
                <a href="{{ route('dashboard') }}#tindakan" class="relative grid size-10 place-items-center rounded-lg text-brand-200 hover:bg-white/10 hover:text-white" x-data
                   x-bind:aria-label="'Perlu tindakan: ' + $store.door.doors.filter(d => d.pending || d.forced_open).length">
                    <x-icon name="bell" />
                    <span x-show="$store.door.doors.some(d => d.pending || d.forced_open)" x-cloak
                          class="absolute top-1.5 right-1.5 grid min-w-4 place-items-center rounded-full bg-hazard-500 px-1 text-[11px] leading-4 font-bold text-ink-950"
                          x-text="$store.door.doors.filter(d => d.pending || d.forced_open).length"></span>
                </a>
            @endif

            <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false">
                <button type="button" class="flex items-center gap-2.5 rounded-lg py-1 pr-1 pl-1 hover:bg-white/10 sm:pr-2.5" x-on:click="open = !open" x-bind:aria-expanded="open" aria-haspopup="menu">
                    @if ($user?->photo_url)
                        <img src="{{ $user->photo_url }}" alt="" class="size-9 rounded-full object-cover ring-2 ring-white/20">
                    @else
                        <span class="grid size-9 place-items-center rounded-full bg-hazard-500 text-sm font-bold text-ink-950">{{ $initials }}</span>
                    @endif
                    <span class="hidden text-left leading-tight lg:block">
                        <span class="block max-w-[140px] truncate text-sm font-semibold">{{ $displayName }}</span>
                        <span class="block text-xs text-brand-300">{{ $roleLabel }}</span>
                    </span>
                </button>
                <div x-show="open" x-transition.origin.top.right x-cloak class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl bg-white py-1 text-ink-900 shadow-[0_16px_40px_-12px_rgb(14_31_27/0.45)] ring-1 ring-concrete-300" role="menu">
                    @if ($user)
                        <div class="border-b border-concrete-200 px-3.5 py-2.5">
                            <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                            <p class="truncate text-[13px] text-ink-500">{{ $user->email }}</p>
                        </div>
                    @endif
                    @if (Route::has('profile.edit'))
                        <a href="{{ route('profile.edit') }}" class="flex w-full items-center gap-2.5 px-3.5 py-2 hover:bg-concrete-100" role="menuitem">
                            <x-icon name="id-card" :size="18" /> My Profile
                        </a>
                        <div class="my-1 border-t border-concrete-200" role="separator"></div>
                    @endif
                    @if (Route::has('logout'))
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left hover:bg-concrete-100" role="menuitem">
                                <x-icon name="logout" :size="18" /> Keluar dari akun
                            </button>
                        </form>
                    @else
                        <p class="px-3.5 py-2 text-sm text-ink-500">Route logout belum tersedia.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @if ($isAttendanceCapture)
        <div x-data="realTimeClock(@js(config('app.timezone')))" class="px-4 pt-3 pb-4 sm:hidden">
            <p class="truncate text-xs font-medium text-white/80" x-text="date"></p>
            <time class="num mt-1 block font-display text-[28px] leading-tight font-bold tracking-tight tabular-nums"
                  x-text="time"
                  x-bind:datetime="now.toISOString()"></time>
            <p class="num mt-1 text-[11px] text-white/75">
                Jam masuk {{ str_replace(':', '.', $checkInStartTime) }} · pulang {{ str_replace(':', '.', $checkoutStartTime) }}
            </p>
        </div>
    @endif
</header>

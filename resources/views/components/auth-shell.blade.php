{{-- Kerangka dua kolom untuk halaman masuk / daftar / OTP (desain A: panel identitas berpola label rak di kiri, form di kanan) --}}
@props(['title', 'subtitle' => null, 'max' => 'max-w-[400px]'])
<div class="grid min-h-dvh w-full lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
    <aside class="relative hidden flex-col justify-between overflow-hidden bg-brand-900 px-12 py-10 text-white lg:flex" aria-hidden="true">
        {{-- Pola label rak gudang: dekorasi, tidak dibaca pembaca layar --}}
        <svg class="pointer-events-none absolute inset-0 size-full -rotate-6 scale-125 opacity-[0.13]" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <pattern id="rak" width="168" height="92" patternUnits="userSpaceOnUse">
                    <rect x="6" y="8" width="150" height="70" rx="9" fill="none" stroke="#ffffff" stroke-width="1.5" />
                    <text x="20" y="34" fill="#ffffff" font-family="Martian Mono, monospace" font-size="12" letter-spacing="1">RAK B-03</text>
                    <path d="M20 46v20M24 46v20M27 46v20M32 46v20M35 46v20M40 46v20M42 46v20M47 46v20M51 46v20M53 46v20M58 46v20M62 46v20M64 46v20M69 46v20M73 46v20M76 46v20M80 46v20M83 46v20M88 46v20M91 46v20M95 46v20M98 46v20M102 46v20M106 46v20M108 46v20M113 46v20M117 46v20M120 46v20M124 46v20M128 46v20M131 46v20M135 46v20M138 46v20"
                          stroke="#ffffff" stroke-width="1.6" />
                </pattern>
                <linearGradient id="rak-fade" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stop-color="#fff" stop-opacity="1" />
                    <stop offset="0.55" stop-color="#fff" stop-opacity="0.35" />
                    <stop offset="1" stop-color="#fff" stop-opacity="1" />
                </linearGradient>
                <mask id="rak-mask"><rect width="100%" height="100%" fill="url(#rak-fade)" /></mask>
            </defs>
            <rect width="100%" height="100%" fill="url(#rak)" mask="url(#rak-mask)" />
        </svg>

        <div class="relative flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-[10px] bg-hazard-500 text-ink-950"><x-icon name="lock" :size="20" /></span>
            <span class="font-display text-xl font-bold" style="font-stretch: 112%">{{ config('app.name', 'Smart Gudang') }}</span>
        </div>
        <div class="relative max-w-[560px]">
            <p class="font-display text-[56px] leading-[0.98] font-extrabold tracking-[-0.02em] xl:text-[64px]" style="font-stretch: 125%">
                Satu kartu untuk pintu, stok, dan alat.
            </p>
            <p class="mt-5 max-w-[46ch] text-[17px] text-brand-200">Setiap tap kartu di pintu dan setiap scan barang tercatat otomatis, jadi isi gudang selalu bisa dilacak.</p>
        </div>
        <p class="relative text-sm text-brand-300">&copy; {{ now()->year }} {{ config('app.name', 'Smart Gudang') }} · Smart Lock & inventaris gudang</p>
    </aside>

    <section class="relative flex flex-col justify-center bg-concrete-100 px-5 py-10 sm:px-10 lg:bg-white" aria-labelledby="auth-title">
        {{-- HP: identitas ringkas di atas form --}}
        <div class="absolute inset-x-0 top-0 flex h-16 items-center gap-3 bg-brand-900 px-5 text-white lg:hidden">
            <span class="grid size-9 place-items-center rounded-[9px] bg-hazard-500 text-ink-950" aria-hidden="true"><x-icon name="lock" :size="19" /></span>
            <p class="font-display text-lg font-bold" style="font-stretch: 112%">{{ config('app.name', 'Smart Gudang') }}</p>
        </div>
        <div class="mx-auto w-full pt-14 lg:pt-0 {{ $max }}">
            <h1 id="auth-title" class="font-display text-[32px] leading-tight font-bold" style="font-stretch: 118%">{{ $title }}</h1>
            @if ($subtitle)
                <p class="mt-1.5 text-ink-500">{{ $subtitle }}</p>
            @endif
            <div class="mt-7">
                {{ $slot }}
            </div>
        </div>
    </section>
</div>

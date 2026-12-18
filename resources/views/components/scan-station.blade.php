{{--
    Stasiun scan barcode/QR (logika: resources/js/components/scan-station.js).
    <x-scan-station mode="in"  :endpoint="route('ajax.barang.lookup')" />      Owner: membuka form barang masuk
    <x-scan-station mode="out" :endpoint="route('ajax.barang.keluar.scan')" :lookup="route('ajax.barang.lookup')" />
        Non-owner: langsung potong stok. Hasil KAMERA selalu dikonfirmasi dulu.
    Dua cara input: Scanner USB (keyboard) atau Kamera laptop/HP (perlu https atau localhost).
--}}
@props(['mode' => 'out', 'endpoint', 'lookup' => null])
@php $isIn = $mode === 'in'; @endphp
<section id="scan" {{ $attributes->class('panel scroll-mt-24 overflow-hidden') }}
         x-data="scanStation({ mode: @js($mode), endpoint: @js($endpoint), lookupEndpoint: @js($isIn ? $endpoint : $lookup) })"
         x-on:click="input === 'usb' && !$event.target.closest('button, a, input, select, label, textarea') && focus()"
         aria-labelledby="scan-title">

    {{-- Kepala hijau tua: judul + pilihan cara scan --}}
    <header class="flex flex-wrap items-center justify-between gap-3 bg-brand-900 px-[22px] py-3.5 text-white">
        <div class="flex items-center gap-2.5">
            <h2 id="scan-title" class="font-display text-[19px] leading-tight font-bold" style="font-stretch: 112%">{{ $isIn ? 'Scan barang masuk' : 'Scan barang keluar' }}</h2>
            <x-status-badge :status="$isIn ? 'in' : 'out'" />
        </div>
        <div class="inline-flex rounded-[10px] bg-brand-800 p-1 ring-1 ring-white/10" role="group" aria-label="Cara scan">
            <button type="button" class="inline-flex h-9 items-center gap-1.5 rounded-[7px] px-3 text-sm font-semibold transition-colors"
                    x-bind:class="input === 'usb' ? 'bg-white text-brand-900' : 'text-brand-200 hover:text-white'"
                    x-bind:aria-pressed="input === 'usb'" x-on:click="setInput('usb')">
                <x-icon name="scan" :size="17" /> Scanner USB
            </button>
            <button type="button" class="inline-flex h-9 items-center gap-1.5 rounded-[7px] px-3 text-sm font-semibold transition-colors"
                    x-bind:class="input === 'kamera' ? 'bg-hazard-500 text-ink-950' : 'text-brand-200 hover:text-white'"
                    x-bind:aria-pressed="input === 'kamera'" x-on:click="setInput('kamera')">
                <x-icon name="camera" :size="17" /> Kamera
            </button>
        </div>
    </header>

    <div class="grid gap-x-7 gap-y-5 p-[22px] lg:grid-cols-[minmax(0,1fr)_290px]">
        <div class="min-w-0">
            {{-- ===== Mode kamera ===== --}}
            <div x-show="input === 'kamera'" x-cloak>
                <div class="relative aspect-[4/3] overflow-hidden rounded-xl bg-ink-950 sm:aspect-video">
                    <video x-ref="video" class="absolute inset-0 size-full object-cover" muted playsinline autoplay
                           x-bind:class="camState === 'on' ? 'opacity-100' : 'opacity-0'"></video>

                    {{-- Bingkai bidik --}}
                    <div class="pointer-events-none absolute inset-0 grid place-items-center" x-show="camState === 'on'" aria-hidden="true">
                        <p class="absolute top-3 left-1/2 -translate-x-1/2 rounded-full bg-ink-950/60 px-3 py-1 text-[13px] whitespace-nowrap text-white">Arahkan barcode atau QR barang ke dalam bingkai</p>
                        <div class="relative size-[46%] min-h-[150px] min-w-[150px] max-sm:size-[60%]">
                            @foreach (['top-0 left-0 border-t-4 border-l-4 rounded-tl-xl', 'top-0 right-0 border-t-4 border-r-4 rounded-tr-xl', 'bottom-0 left-0 border-b-4 border-l-4 rounded-bl-xl', 'bottom-0 right-0 border-b-4 border-r-4 rounded-br-xl'] as $corner)
                                <span class="absolute size-9 border-hazard-500 {{ $corner }}"></span>
                            @endforeach
                            <span class="cam-laser absolute inset-x-2 h-0.5 rounded bg-hazard-500 shadow-[0_0_12px_2px_rgb(255_194_14/0.6)]"></span>
                        </div>
                    </div>

                    {{-- Status kamera --}}
                    <div class="absolute inset-0 grid place-items-center p-6 text-center text-white" x-show="camState !== 'on'">
                        <div x-show="camState === 'starting'" class="flex flex-col items-center gap-3">
                            <span class="spinner size-7 border-white/30 border-t-white"></span>
                            <p>Membuka kamera… Izinkan akses kamera bila browser bertanya.</p>
                        </div>
                        <div x-show="camState === 'paused' || camState === 'off'" class="flex flex-col items-center gap-3">
                            <x-icon name="camera" :size="34" class="text-brand-300" />
                            <p>Kamera dijeda.</p>
                            <button type="button" class="btn btn-scan btn-sm" x-on:click="startCamera()">Nyalakan kamera</button>
                        </div>
                        <div x-show="camState === 'error'" class="flex max-w-md flex-col items-center gap-3">
                            <x-icon name="alert" :size="34" class="text-hazard-500" />
                            <p x-text="camError"></p>
                            <div class="flex flex-wrap justify-center gap-2">
                                <button type="button" class="btn btn-scan btn-sm" x-on:click="startCamera()" x-show="cameraSupported">Coba lagi</button>
                                <button type="button" class="btn btn-secondary btn-sm" x-on:click="setInput('usb')">Pakai scanner USB</button>
                            </div>
                        </div>
                    </div>

                    <p x-show="mode === 'in' && input === 'kamera' && state === 'warning'"
                       x-cloak x-text="message" role="status"
                       class="absolute inset-x-3 bottom-3 rounded-lg bg-amber-950/85 px-3 py-2 text-center text-sm font-medium text-white">
                    </p>

                    <x-scan-candidate :mode="$mode" class="absolute inset-x-3 bottom-3" />
                </div>

                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <label class="min-w-[200px] flex-1 sm:max-w-xs" x-show="cameras.length > 1">
                        <span class="label">Kamera</span>
                        <select class="input" x-model="cameraId" x-on:change="switchCamera($event.target.value)">
                            <template x-for="c in cameras" :key="c.id">
                                <option x-bind:value="c.id" x-text="c.label" x-bind:selected="c.id === cameraId"></option>
                            </template>
                        </select>
                    </label>
                    @unless ($isIn)
                        <label class="w-24">
                            <span class="label">Jumlah</span>
                            <input type="number" min="1" max="999" step="1" inputmode="numeric" x-model.number="qty" x-on:blur="qty = clampQty(qty)" class="input num text-center">
                        </label>
                    @endunless
                    <button type="button" class="btn btn-secondary" x-show="camState === 'on' || camState === 'paused'" x-on:click="toggleCamera()"
                            x-text="camState === 'on' ? 'Jeda kamera' : 'Lanjutkan kamera'"></button>
                </div>
                <p class="hint">Hasil kamera selalu dikonfirmasi dulu agar tidak tercatat tanpa sengaja. Di HP, kamera belakang dipakai otomatis.</p>
            </div>

            {{-- ===== Mode scanner USB / ketik manual ===== --}}
            <div x-show="input === 'usb'">
                <x-scan-candidate :mode="$mode" class="mb-3 ring-2 ring-hazard-500" />
                <form class="flex flex-col gap-2 sm:flex-row sm:items-end" x-on:submit.prevent="enqueue(code, source()); code = ''">
                    <label class="scan-field min-w-0 flex-1">
                        <span class="label">Kode barang</span>
                        <span class="relative block">
                            <x-icon name="scan" :size="22" class="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-ink-400" />
                            {{-- Sengaja TIDAK disabled saat loading: ketikan scanner berikutnya tetap tertangkap lalu diantre --}}
                            <input x-ref="input" x-model="code" x-on:keydown="onInputKey($event)"
                                   type="text" inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="send"
                                   maxlength="80" aria-describedby="scan-status"
                                   class="input h-14 pl-12 font-code text-base tracking-wide uppercase placeholder:font-sans placeholder:tracking-normal placeholder:normal-case"
                                   placeholder="{{ $isIn ? 'Scan atau ketik kode barang' : 'Scan atau ketik kode' }}">
                            <span class="scan-laser" aria-hidden="true"></span>
                        </span>
                    </label>
                    @unless ($isIn)
                        <label class="flex items-center gap-2 sm:block sm:w-24">
                            <span class="label sm:mb-1">Jumlah</span>
                            <input type="number" min="1" max="999" step="1" inputmode="numeric" x-model.number="qty" x-on:blur="qty = clampQty(qty)"
                                   x-on:keydown.enter.prevent="$refs.input.focus()"
                                   class="input num h-14 w-24 text-center text-lg" aria-label="Jumlah per scan">
                        </label>
                    @endunless
                    <button type="submit" class="btn btn-scan h-14 px-6 text-base" x-bind:disabled="!code.trim()">
                        <span class="spinner" x-show="busy" x-cloak></span>
                        <span>{{ $isIn ? 'Cari barang' : 'Catat keluar' }}</span>
                    </button>
                </form>
                <p class="hint">Scanner bisa langsung dipakai tanpa mengklik kolom. Ketik manual lalu tekan Enter.</p>
            </div>

            <div id="scan-status" class="mt-3 flex min-h-12 items-start gap-2.5 rounded-[10px] px-3.5 py-3" x-bind:class="statusClass" role="status" aria-live="polite">
                <span class="mt-0.5">
                    <template x-if="state === 'loading' || state === 'reading'"><span class="spinner block"></span></template>
                    <template x-if="state === 'success'"><x-icon name="check" :size="18" /></template>
                    <template x-if="state === 'warning'"><x-icon name="alert" :size="18" /></template>
                    <template x-if="state === 'error'"><x-icon name="x" :size="18" /></template>
                    <template x-if="state === 'idle'"><x-icon name="scan" :size="18" /></template>
                </span>
                <p class="min-w-0 flex-1 leading-snug font-medium break-words" x-text="state === 'reading' ? 'Membaca barcode' : message"></p>
                <span x-show="queue.length" x-cloak class="badge badge-pending shrink-0" x-text="queue.length + ' antre'"></span>
            </div>

            <template x-if="demo && input === 'usb'">
                <div class="mt-3 flex flex-wrap items-center gap-1.5 text-sm text-ink-500">
                    <span>Kode contoh mode demo:</span>
                    <template x-for="c in demoCodes" :key="c">
                        <button type="button" class="code rounded-md border border-dashed border-concrete-300 px-1.5 py-0.5 hover:border-ink-400 hover:bg-concrete-50" x-on:click="useDemoCode(c)" x-text="c"></button>
                    </template>
                </div>
            </template>
        </div>

        <aside class="min-w-0 border-t border-concrete-100 pt-4 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-6" aria-label="Riwayat scan sesi ini">
            <h3 class="text-sm font-semibold text-ink-700">Scan terakhir di sesi ini</h3>
            <p class="mt-2 text-sm text-ink-500" x-show="!recent.length">Belum ada scan. Hasil setiap scan muncul di sini agar mudah dicek ulang.</p>
            <ul class="mt-2 divide-y divide-concrete-100" x-show="recent.length" x-cloak>
                <template x-for="r in recent" :key="r.id">
                    <li class="flex items-start gap-3 py-2.5">
                        <span class="mt-1.5 size-2 shrink-0 rounded-full" x-bind:class="{ 'bg-ok-500': r.status === 'success', 'bg-warn-500': r.status === 'warning', 'bg-bad-500': r.status === 'error' }"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold" x-text="r.label" x-bind:title="r.label"></p>
                            <p class="truncate text-[13px]" x-bind:class="r.status === 'error' ? 'text-bad-700' : 'text-ink-500'" x-text="r.note || r.code" x-bind:title="r.code"></p>
                        </div>
                        <p class="num shrink-0 text-[13px] text-ink-500" x-text="r.time"></p>
                    </li>
                </template>
            </ul>
        </aside>
    </div>
</section>

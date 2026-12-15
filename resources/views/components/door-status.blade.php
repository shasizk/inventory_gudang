{{-- Kartu status Smart Lock (desain A). Data: $store.door, polling /ajax/door/status tiap detik. Satu kartu per pintu dari backend. --}}
<section {{ $attributes->class('grid gap-4') }} x-data aria-labelledby="door-title">
    <h2 id="door-title" class="sr-only">Status pintu</h2>

    {{-- Placeholder saat data pertama belum datang --}}
    <div class="panel space-y-3 p-[22px]" x-show="$store.door.loading && !$store.door.doors.length" aria-hidden="true">
        <div class="skeleton h-6 w-36"></div><div class="skeleton h-4 w-48"></div><div class="skeleton h-10 w-full"></div>
    </div>

    <div class="panel flex items-start gap-3 bg-bad-50 px-[22px] py-4 text-bad-700" x-show="!$store.door.loading && $store.door.error && !$store.door.doors.length" x-cloak role="alert">
        <x-icon name="alert" class="mt-0.5" />
        <div>
            <p class="font-semibold">Status pintu tidak dapat dimuat</p>
            <p class="text-sm" x-text="$store.door.error + ' Halaman mencoba lagi otomatis.'"></p>
        </div>
    </div>

    <template x-for="door in $store.door.doors" :key="door.id">
        <article class="panel @container flex flex-col p-[22px]"
                 x-bind:class="door.forced_open || !door.online ? 'ring-2 ring-bad-500' : (door.pending ? 'ring-2 ring-hazard-500' : '')">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <h3 class="panel-title text-[20px]" x-text="door.name"></h3>
                    <p class="mt-1 flex items-center gap-1.5 text-sm font-semibold" x-bind:class="door.online ? 'text-ok-700' : 'text-bad-700'">
                        <span class="size-2 shrink-0 rounded-full" x-bind:class="door.online ? 'bg-ok-500' : 'bg-bad-500'"></span>
                        <span x-text="door.online ? 'Perangkat terhubung' : (door.last_seen ? 'Perangkat terputus · terakhir aktif ' + $store.door.seen(door) : 'Perangkat belum pernah terhubung')"></span>
                    </p>
                </div>
                {{-- Status kunci (bukan tombol: kunci dikendalikan perangkat di pintu) --}}
                <span class="inline-flex h-10 shrink-0 items-center gap-2 rounded-[10px] px-3.5 text-sm font-bold"
                      x-bind:class="!door.online ? 'bg-concrete-200 text-ink-500' : (door.locked ? 'bg-brand-900 text-white' : 'bg-hazard-500 text-ink-950')">
                    <span x-show="door.locked"><x-icon name="lock" :size="17" /></span>
                    <span x-show="!door.locked" x-cloak><x-icon name="unlock" :size="17" /></span>
                    <span x-text="door.locked ? 'Terkunci' : 'Kunci terbuka'"></span>
                </span>
            </div>

            <p class="mt-4 flex items-center gap-2 rounded-[10px] px-3.5 py-2.5 text-sm"
               x-bind:class="door.door_open === true ? 'bg-warn-50 text-warn-700' : 'bg-concrete-100 text-ink-700'">
                <x-icon name="door" :size="17" />
                <span><span class="font-semibold">Sensor pintu:</span>
                <span x-text="door.door_open === null
                    ? 'belum menerima data sensor'
                    : door.online
                      ? (door.door_open ? 'pintu terbuka' : 'pintu tertutup')
                      : (door.door_open ? 'terbuka saat terakhir terhubung' : 'tertutup saat terakhir terhubung')"></span></span>
            </p>

            <div x-show="door.forced_open" x-cloak
                 class="mt-3 flex items-start gap-2.5 rounded-[10px] bg-bad-500 px-3.5 py-3 text-sm text-white"
                 role="alert" aria-live="assertive">
                <x-icon name="alert" class="mt-0.5 shrink-0" />
                <div>
                    <p class="font-bold">PERINGATAN: PINTU DIBUKA PAKSA</p>
                    <p x-text="door.forced_open?.message"></p>
                    <p class="mt-1 text-xs opacity-90" x-show="door.forced_open?.at"
                       x-text="'Terdeteksi ' + $store.door.seen({ last_seen: door.forced_open?.at }) + '. Peringatan hilang setelah sensor membaca pintu tertutup.'"></p>
                </div>
            </div>

            {{-- Verifikasi 2 langkah: tiga langkah berurutan, langkah aktif kuning --}}
            <template x-if="door.pending">
                <div class="mt-4">
                    <ol class="grid gap-1.5 text-sm @md:grid-cols-3" aria-label="Langkah verifikasi">
                        <li class="rounded-lg bg-ok-50 px-3 py-2.5">
                            <span class="block text-xs font-semibold text-ok-700">1 · <span x-text="door.pending.role"></span> tap</span>
                            <span class="block truncate font-semibold" x-text="door.pending.technician"></span>
                        </li>
                        <li class="rounded-lg px-3 py-2.5" aria-current="step"
                            x-bind:class="$store.door.phase(door) === 'timeout' ? 'bg-bad-50 text-bad-700' : 'bg-hazard-500 text-ink-950'">
                            <span class="block text-xs font-semibold">2 · Admin tap</span>
                            <span class="block font-semibold" x-show="$store.door.phase(door) !== 'timeout'">
                                Menunggu, <span class="font-code" x-text="'00:' + String($store.door.remaining(door)).padStart(2, '0')"></span>
                            </span>
                            <span class="block font-semibold" x-show="$store.door.phase(door) === 'timeout'">Waktu habis</span>
                        </li>
                        <li class="rounded-lg bg-concrete-100 px-3 py-2.5 text-ink-500">
                            <span class="block text-xs font-semibold">3 · Pintu terbuka</span>
                            <span class="block font-semibold">Otomatis</span>
                        </li>
                    </ol>
                    <p class="mt-2 text-sm text-ink-500" x-text="$store.door.phase(door) === 'timeout'
                        ? door.pending.technician + ' perlu tap kartu ulang di pintu.'
                        : 'Tempelkan kartu Admin di reader ' + door.name + '. Tindakan ini di pintu, bukan di layar.'"></p>
                </div>
            </template>

            {{-- Umpan balik singkat setelah verifikasi selesai --}}
            <template x-if="!door.pending && $store.door.events[door.id]">
                <p class="mt-4 flex items-center gap-2 rounded-[10px] px-3.5 py-2.5 text-sm font-semibold"
                   x-bind:class="$store.door.events[door.id].type === 'opened' ? 'bg-ok-50 text-ok-700' : 'bg-bad-50 text-bad-700'" role="status">
                    <span x-text="$store.door.events[door.id].type === 'opened'
                        ? 'Verifikasi berhasil. Pintu dibuka untuk ' + $store.door.events[door.id].technician + '.'
                        : 'Verifikasi gagal: tidak ada tap Admin dalam 30 detik.'"></span>
                </p>
            </template>

            <p class="mt-4 border-t border-concrete-100 pt-3 text-sm text-ink-500" x-show="!door.pending && !$store.door.events[door.id]">
                <span class="font-semibold text-ink-700">Terakhir:</span> <span x-text="door.last_event"></span>
            </p>
            <p class="mt-2 text-xs text-ink-500" x-show="$store.door.updatedAt" x-cloak>
                Diperbarui <span x-text="$store.door.updatedLabel"></span>
            </p>
        </article>
    </template>
</section>

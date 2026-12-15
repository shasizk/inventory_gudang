@extends('layouts.app')
@section('title', 'Absensi Teknisi & NOC')
@section('section', 'Absensi')

@section('content')
    <div @class(['hidden sm:block' => $canSubmit])>
        <x-page-header
            title="Absensi Teknisi & NOC"
            description="Check-in dan check-out memakai foto dari kamera ponsel di lokasi tugas. Admin melihat rekap di sini."
        />
    </div>

    @if ($canViewAll)
        <section aria-label="Ringkasan absensi {{ \Illuminate\Support\Carbon::parse($attendanceDate)->format('d/m/Y') }}"
                 class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:[grid-template-columns:repeat(5,minmax(0,1fr))]">
            <article x-data="realTimeClock(@js(config('app.timezone')))"
                     class="flex min-w-0 flex-col justify-between rounded-[14px] bg-brand-900 px-4 py-3.5 text-white">
                <p class="truncate text-xs font-medium text-white/80" x-text="date"></p>
                <time class="num my-1 font-display text-[28px] leading-tight font-bold tracking-tight tabular-nums"
                      x-text="time"
                      x-bind:datetime="now.toISOString()"></time>
                <p class="num truncate text-[11px] text-white/75">
                    Jam masuk {{ str_replace(':', '.', $checkInStartTime) }} · pulang {{ str_replace(':', '.', $checkoutStartTime) }}
                </p>
            </article>

            <article class="flex min-w-0 flex-col justify-between rounded-[14px] border border-concrete-200 bg-white px-4 py-3.5">
                <p class="truncate text-xs font-medium text-ink-500">Hadir</p>
                <p class="num mt-2 font-display text-[32px] leading-none font-bold text-ink-900">{{ $present }}</p>
            </article>

            <article class="flex min-w-0 flex-col justify-between rounded-[14px] border border-concrete-200 bg-white px-4 py-3.5">
                <p class="truncate text-xs font-medium text-ink-500">Terlambat</p>
                <p class="num mt-2 font-display text-[32px] leading-none font-bold text-warn-700">{{ $late }}</p>
            </article>

            <article class="flex min-w-0 flex-col justify-between rounded-[14px] border border-concrete-200 bg-white px-4 py-3.5">
                <p class="truncate text-xs font-medium text-ink-500">Belum check-out</p>
                <p class="num mt-2 font-display text-[32px] leading-none font-bold text-in-700">{{ $pendingCheckout }}</p>
            </article>

            <article class="flex min-w-0 flex-col justify-between rounded-[14px] border border-concrete-200 bg-white px-4 py-3.5">
                <p class="truncate text-xs font-medium text-ink-500">Belum hadir</p>
                <p class="num mt-2 font-display text-[32px] leading-none font-bold text-bad-700">{{ $absent }}</p>
            </article>
        </section>
    @else
        <section aria-label="Ringkasan absensi" class="hidden sm:mb-5 sm:grid sm:grid-cols-3">
            <article x-data="realTimeClock(@js(config('app.timezone')))"
                     class="hidden min-w-0 flex-col justify-between rounded-[14px] bg-brand-900 px-4 py-3.5 text-white sm:flex">
                <p class="truncate text-xs font-medium text-white/80" x-text="date"></p>
                <time class="num my-1 font-display text-[28px] leading-tight font-bold tracking-tight tabular-nums"
                      x-text="time"
                      x-bind:datetime="now.toISOString()"></time>
                <p class="num truncate text-[11px] text-white/75">
                    Jam masuk {{ str_replace(':', '.', $checkInStartTime) }} · pulang {{ str_replace(':', '.', $checkoutStartTime) }}
                </p>
            </article>

            <article class="hidden min-w-0 flex-col justify-between rounded-[14px] border border-concrete-200 bg-white px-4 py-3.5 sm:flex">
                <p class="text-xs font-medium text-ink-500">Status hari ini</p>
                <p class="mt-2 text-lg font-bold text-ink-900">
                    @if (! $todayAttendance)
                        Belum check-in
                    @elseif (! $todayAttendance->check_out_at)
                        Sudah check-in, belum check-out
                    @else
                        Absensi lengkap
                    @endif
                </p>
            </article>

            <article class="hidden min-w-0 flex-col justify-between rounded-[14px] border border-concrete-200 bg-white px-4 py-3.5 sm:flex">
                <p class="text-xs font-medium text-ink-500">Jadwal kerja</p>
                <p class="num mt-2 text-lg font-bold text-ink-900">{{ str_replace(':', '.', $checkInStartTime) }} – {{ str_replace(':', '.', $checkoutStartTime) }}</p>
            </article>
        </section>
    @endif

    @if ($canSubmit)
        @php
            $isCheckInStage = ! $todayAttendance;
            $isCheckOutStage = $todayAttendance && ! $todayAttendance->check_out_at;
            $action = $isCheckInStage ? route('absensi.check-in') : route('absensi.check-out');
            $actionLabel = $isCheckInStage ? 'check-in' : 'check-out';
            $buttonLabel = $isCheckInStage ? 'Ambil foto & check-in' : 'Ambil foto & check-out';
        @endphp

        <section class="-mt-6 mb-5 space-y-3 sm:mt-0"
                 x-data="{
                     ...attendanceCamera(),
                     locationText: 'Mencari lokasi...',
                     accuracyText: null,
                     initAttendanceView() {
                         this.$nextTick(() => this.startCamera());
                         if (navigator.geolocation) {
                             navigator.geolocation.getCurrentPosition(
                                 (pos) => {
                                     if (this.$refs.latitude) this.$refs.latitude.value = pos.coords.latitude;
                                     if (this.$refs.longitude) this.$refs.longitude.value = pos.coords.longitude;
                                     this.locationText = `${Number(pos.coords.latitude).toFixed(5)}, ${Number(pos.coords.longitude).toFixed(5)}`;
                                     this.accuracyText = pos.coords.accuracy ? `akurasi ${Math.round(pos.coords.accuracy)} m` : null;
                                 },
                                 () => {
                                     this.locationText = 'Lokasi tidak diizinkan';
                                     this.accuracyText = null;
                                 },
                                 { enableHighAccuracy: true, timeout: 10000 }
                             );
                         } else {
                             this.locationText = 'Lokasi tidak didukung';
                         }
                     }
                 }"
                 x-init="initAttendanceView()">

            @if (! $todayAttendance || (! $todayAttendance->check_out_at && $checkoutAllowed))
                <form method="POST" action="{{ $action }}" enctype="multipart/form-data"
                      class="overflow-hidden rounded-2xl border border-concrete-200/80 bg-white shadow-xs"
                      x-on:submit.prevent="submitAttendance($event)">
                    @csrf
                    <input x-ref="photo" class="sr-only" type="file" name="photo" accept="image/jpeg" required>
                    <input x-ref="latitude" type="hidden" name="latitude">
                    <input x-ref="longitude" type="hidden" name="longitude">

                    <div x-ref="cameraFrame" class="relative mx-auto mt-3.5 w-[calc(100%-28px)] max-w-md overflow-hidden rounded-2xl text-white"
                         style="aspect-ratio: 3 / 4; background-color: #0b2420;">
                        <video x-ref="video" x-show="cameraReady && !captured" x-cloak autoplay playsinline muted
                               aria-label="Pratinjau kamera absensi"
                               class="absolute inset-0 h-full w-full object-cover"></video>
                        <img x-show="captured" x-cloak x-bind:src="preview"
                             alt="Pratinjau foto bukti absensi"
                             class="absolute inset-0 h-full w-full object-cover">

                        <div x-show="!captured" class="relative flex h-full w-full flex-col items-center justify-between p-4">
                            <p class="z-10 text-center text-xs font-medium text-white/90" x-text="faceMessage()"></p>

                            <div class="pointer-events-none absolute inset-0 flex items-center justify-center px-10">
                                <div class="h-[64%] w-[72%] rounded-full border-2 border-dashed transition-colors"
                                     x-bind:class="faceInside ? 'border-ok-500' : faceCount ? 'border-warn-600' : 'border-white/75'"></div>
                            </div>

                            <div class="h-4"></div>
                        </div>

                        <div class="absolute inset-x-2.5 bottom-2.5 flex items-center gap-2 rounded-xl bg-black/45 px-3 py-2 text-xs text-white/90 backdrop-blur-xs">
                            <x-icon name="info" :size="15" class="shrink-0 text-white/80" />
                            <span class="truncate" x-text="accuracyText ? `Lokasi: ${locationText} · ${accuracyText}` : `Lokasi: ${locationText}`"></span>
                        </div>
                    </div>

                    <div class="mx-auto max-w-md px-3.5 pt-3.5 pb-4">
                        <p x-show="error" x-cloak role="alert" class="mb-2.5 text-center text-xs font-medium text-bad-700" x-text="error"></p>

                        <div class="space-y-2.5">
                            <template x-if="!captured">
                                <button type="button"
                                        class="btn w-full justify-center gap-2 rounded-xl bg-hazard-500 px-4 py-3 text-sm font-semibold text-ink-950 hover:bg-hazard-400"
                                        x-on:click="cameraReady ? capturePhoto() : startCamera()"
                                        x-bind:disabled="cameraStarting || (cameraReady && (!faceDetectionReady || !faceInside))">
                                    <x-icon name="camera" :size="18" />
                                    <span x-text="cameraStarting ? 'Menyiapkan kamera...' : cameraReady && faceInside ? '{{ $buttonLabel }}' : cameraReady ? faceMessage() : 'Aktifkan kamera'"></span>
                                </button>
                            </template>

                            <template x-if="captured">
                                <div class="flex gap-2">
                                    <button type="button"
                                            class="btn btn-secondary flex-1 justify-center gap-2 rounded-xl py-2.5 text-xs font-semibold"
                                            x-on:click="clearPhoto()">
                                        <x-icon name="camera" :size="16" />
                                        <span>Ambil ulang</span>
                                    </button>
                                    <button type="submit"
                                            class="btn flex-1 justify-center gap-2 rounded-xl bg-hazard-500 px-4 py-2.5 text-xs font-semibold text-ink-950 hover:bg-hazard-400"
                                            x-bind:disabled="!consented || submitting">
                                        <x-icon name="check" :size="16" />
                                        <span x-text="submitting ? 'Menyimpan...' : 'Simpan {{ $actionLabel }}'"></span>
                                    </button>
                                </div>
                            </template>

                            <label x-show="captured" x-cloak class="flex items-start gap-2 rounded-xl bg-concrete-50 px-3 py-2 text-[11px] leading-snug text-ink-600">
                                <input x-model="consented" type="checkbox" name="consent" value="1" class="check mt-0.5 shrink-0">
                                <span>Saya setuju foto, waktu, dan lokasi tersimpan sebagai bukti kehadiran.</span>
                            </label>
                        </div>

                        <p class="mt-3 text-center text-xs text-ink-500">
                            Foto, waktu, dan lokasi tersimpan sebagai bukti kehadiran.
                        </p>
                    </div>
                </form>
            @elseif ($isCheckOutStage && ! $checkoutAllowed)
                <div class="mx-auto max-w-md rounded-2xl border border-concrete-200/80 bg-white p-4 shadow-xs">
                    <p class="text-sm font-semibold text-ink-900">Check-in tercatat pukul {{ $todayAttendance->check_in_at->format('H.i') }}</p>
                    <p class="mt-1 text-xs text-ink-500">Check-out dapat dilakukan mulai pukul {{ str_replace(':', '.', $checkoutStartTime) }}.</p>
                </div>
            @else
                <div class="mx-auto max-w-md rounded-2xl border border-concrete-200/80 bg-white p-4 shadow-xs">
                    <p class="text-sm font-semibold text-ok-700">Absensi hari ini sudah lengkap</p>
                    <p class="mt-1 text-xs text-ink-500">
                        Check-in {{ $todayAttendance->check_in_at->format('H.i') }} · Check-out {{ $todayAttendance->check_out_at->format('H.i') }}
                    </p>
                </div>
            @endif

            <div class="mx-auto flex max-w-md items-center gap-3.5 rounded-2xl border border-concrete-200/80 bg-white px-4 py-3.5 shadow-xs">
                <div class="grid size-11 shrink-0 place-items-center rounded-xl bg-concrete-100 text-ink-500">
                    <x-icon name="clock" :size="20" />
                </div>
                <div class="min-w-0">
                    @if (! $todayAttendance)
                        <p class="text-sm font-bold text-ink-900">Check-out</p>
                        <p class="text-xs text-ink-500">Bisa dilakukan setelah check-in</p>
                    @elseif (! $todayAttendance->check_out_at)
                        <p class="text-sm font-bold text-ink-900">Check-out</p>
                        <p class="text-xs text-ink-500">
                            @if ($checkoutAllowed)
                                Sudah tersedia mulai pukul {{ str_replace(':', '.', $checkoutStartTime) }}
                            @else
                                Bisa dilakukan mulai pukul {{ str_replace(':', '.', $checkoutStartTime) }}
                            @endif
                        </p>
                    @else
                        <p class="text-sm font-bold text-ink-900">Selesai bertugas</p>
                        <p class="text-xs text-ink-500">Durasi tercatat pada rekap hari ini</p>
                    @endif
                </div>
            </div>
        </section>
    @endif

    @if ($canViewAll)
        <x-table :rows="$attendance" empty-icon="clock"
                 empty-title="Belum ada staf Teknisi atau NOC" empty-text="Staf yang sesuai filter akan tampil di sini.">
            <x-slot:toolbar>
                <x-filter-bar placeholder="Cari nama" :search="$canViewAll">
                    <label class="flex items-center gap-2">
                        <span class="sr-only">Tanggal</span>
                        <input type="date" name="date" value="{{ $attendanceDate }}" class="input w-auto" aria-label="Tanggal">
                    </label>
                    <label class="flex items-center gap-2">
                        <span class="sr-only">Peran</span>
                        <select name="role" class="input w-auto" aria-label="Peran">
                            <option value="">Teknisi & NOC</option>
                            <option value="teknisi" @selected(request('role') === 'teknisi')>Teknisi</option>
                            <option value="noc" @selected(request('role') === 'noc')>NOC</option>
                        </select>
                    </label>
                    <x-slot:actions>
                        <x-button href="{{ route('absensi.rekap-bulanan') }}" variant="secondary" icon="download">Rekap bulan ini</x-button>
                    </x-slot:actions>
                </x-filter-bar>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Nama</th>
                    <th>Check-in</th>
                    <th>Check-out</th>
                    <th>Durasi</th>
                    <th>Status</th>
                </tr>
            </x-slot:head>

            @foreach ($attendance as $staff)
                @php
                    $a = $staff->attendances->first();

                    $lateLabel = null;
                    if ($a && $a->check_in_at) {
                        $scheduleStart = $a->check_in_at->copy()->setTimeFromTimeString($checkInStartTime);
                        if ($a->check_in_at->gt($scheduleStart)) {
                            $lateMinutes = (int) $scheduleStart->diffInMinutes($a->check_in_at);

                            if ($lateMinutes >= 60) {
                                $hours = intdiv($lateMinutes, 60);
                                $remainingMinutes = $lateMinutes % 60;
                                $lateLabel = $remainingMinutes > 0
                                    ? "Terlambat {$hours} jam {$remainingMinutes} m"
                                    : "Terlambat {$hours} jam";
                            } else {
                                $lateLabel = "Terlambat {$lateMinutes} m";
                            }
                        }
                    }

                    $checkInLocation = $a?->check_in_location
                        ?? ($a && $a->check_in_latitude !== null && $a->check_in_longitude !== null
                            ? number_format((float) $a->check_in_latitude, 5, '.', '') . ', ' . number_format((float) $a->check_in_longitude, 5, '.', '')
                            : null);

                    $checkOutLocation = $a?->check_out_location
                        ?? ($a && $a->check_out_latitude !== null && $a->check_out_longitude !== null
                            ? number_format((float) $a->check_out_latitude, 5, '.', '') . ', ' . number_format((float) $a->check_out_longitude, 5, '.', '')
                            : null);
                @endphp
                <tr>
                    <td>
                        <p class="font-semibold text-ink-900">{{ $staff->name }}</p>
                        <p class="text-xs text-ink-500">{{ strtoupper($staff->role) === 'NOC' ? 'NOC' : ucfirst($staff->role) }}</p>
                    </td>
                    <td>
                        @if ($a?->check_in_at)
                            <div class="flex items-center gap-3">
                                @if ($a->check_in_photo)
                                    <a href="{{ route('absensi.photo', [$a, 'check-in']) }}" target="_blank" rel="noopener"
                                       aria-label="Buka foto check-in {{ $staff->name }}" title="Klik untuk memperbesar foto"
                                       class="grid size-11 shrink-0 place-items-center rounded-xl bg-concrete-100 text-ink-500 transition hover:bg-concrete-200 hover:text-ink-900">
                                        <x-icon name="camera" :size="18" />
                                    </a>
                                @else
                                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-concrete-100 text-ink-300">
                                        <x-icon name="camera" :size="18" />
                                    </span>
                                @endif
                                <div>
                                    <p class="num font-semibold text-ink-900">{{ $a->check_in_at->format('H.i') }}</p>
                                    @if ($checkInLocation)
                                        <p class="mt-0.5 text-xs text-ink-500">{{ $checkInLocation }}</p>
                                    @endif
                                </div>
                            </div>
                        @else
                            <span class="text-ink-400">–</span>
                        @endif
                    </td>
                    <td>
                        @if ($a?->check_out_at)
                            <div class="flex items-center gap-3">
                                @if ($a->check_out_photo)
                                    <a href="{{ route('absensi.photo', [$a, 'check-out']) }}" target="_blank" rel="noopener"
                                       aria-label="Buka foto check-out {{ $staff->name }}" title="Klik untuk memperbesar foto"
                                       class="grid size-11 shrink-0 place-items-center rounded-xl bg-concrete-100 text-ink-500 transition hover:bg-concrete-200 hover:text-ink-900">
                                        <x-icon name="camera" :size="18" />
                                    </a>
                                @else
                                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-concrete-100 text-ink-300">
                                        <x-icon name="camera" :size="18" />
                                    </span>
                                @endif
                                <div>
                                    <p class="num font-semibold text-ink-900">{{ $a->check_out_at->format('H.i') }}</p>
                                    @if ($checkOutLocation)
                                        <p class="mt-0.5 text-xs text-ink-500">{{ $checkOutLocation }}</p>
                                    @endif
                                </div>
                            </div>
                        @else
                            <span class="text-ink-400">–</span>
                        @endif
                    </td>
                    <td class="num text-ink-800">
                        @if ($a?->check_in_at)
                            <x-cell.duration :from="$a->check_in_at" :to="$a->check_out_at" />
                        @else
                            <span class="text-ink-400">–</span>
                        @endif
                    </td>
                    <td>
                        @if (! $a)
                            <span class="inline-flex items-center rounded-lg border border-concrete-200 bg-concrete-50 px-2.5 py-1 text-xs font-semibold text-ink-700">
                                Belum check-in
                            </span>
                        @elseif (! $a->check_out_at)
                            @if ($lateLabel)
                                <x-status-badge status="warning">{{ $lateLabel }}</x-status-badge>
                            @else
                                <x-status-badge status="info">Sedang bertugas</x-status-badge>
                            @endif
                        @else
                            <x-status-badge status="success">Selesai</x-status-badge>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-table>

        <p class="mt-3 flex items-start gap-2 text-xs text-ink-500">
            <x-icon name="info" :size="16" class="mt-0.5 text-ink-400" />
            <span>Klik foto untuk memperbesar beserta waktu dan lokasi pengambilan. Terlambat dihitung dari jam masuk {{ str_replace(':', '.', $checkInStartTime) }}.</span>
        </p>
    @endif
@endsection
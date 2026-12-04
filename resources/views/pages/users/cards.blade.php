{{--
    $cards: daftar kartu RFID
    $templates: template yang tersedia untuk kartu baru
--}}
@extends('layouts.app')
@section('title', 'Kartu RFID')
@section('section', 'User management')

@section('content')
    @php
        $__missing = array_values(array_diff(['cards', 'templates'], array_keys(get_defined_vars())));
        $cards ??= collect();
        $templates ??= collect();
    @endphp

    <x-dev-missing :vars="$__missing" />

    @if (request()->boolean('baru'))
        <div x-data x-init="$nextTick(() => $dispatch('open-modal', { name: 'card-form', mode: 'create' }))"></div>
    @endif

    <x-page-header title="Kartu RFID" description="Kartu yang terdaftar langsung bisa dipakai di pintu, tanpa mengubah program ESP32.">
        <x-slot:actions>
            <a href="{{ route('card-templates.index') }}" class="btn btn-secondary">
                Tambah template
            </a>
            <x-button icon="plus" x-on:click="$dispatch('open-modal', { name: 'card-form', mode: 'create' })">
                Daftarkan kartu
            </x-button>
        </x-slot:actions>
    </x-page-header>

    <x-table :rows="$cards" empty-icon="id-card"
             empty-title="Belum ada kartu terdaftar"
             empty-text="Daftarkan kartu Admin dan Teknisi. Teknisi harus menunggu tap kartu Admin sebelum pintu dibuka.">
        <x-slot:toolbar>
            <x-filter-bar placeholder="Cari UID atau nama pemilik">
                <select name="role" class="input w-auto" aria-label="Peran">
                    <option value="">Semua peran</option>
                    @foreach (['owner' => 'Owner', 'admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>UID kartu</th>
                <th>Pemilik</th>
                <th>Peran</th>
                <th>Cara akses</th>
                <th>Status</th>
                <th>Terakhir dipakai</th>
                <th class="w-px"><span class="sr-only">Aksi</span></th>
            </tr>
        </x-slot:head>

        @foreach ($cards as $card)
            @php $active = filter_var($card->active, FILTER_VALIDATE_BOOL); @endphp
            <tr @class(['text-ink-500' => ! $active])>
                <td><x-cell.code :value="$card->uid" group /></td>
                <td><x-cell.text :value="$card->name" max="24ch" strong /></td>
                <td><x-status-badge :status="$card->role" /></td>
                <td class="text-sm whitespace-nowrap">
                    {{ strtolower((string) $card->role) === 'teknisi' ? 'Menunggu Admin (30 detik)' : 'Langsung' }}
                </td>
                <td>
                    @if ($active)
                        <x-status-badge status="success" :icon="false">Aktif</x-status-badge>
                    @else
                        <x-status-badge status="neutral">Diblokir</x-status-badge>
                    @endif
                </td>
                <td><x-cell.datetime :value="$card->last_used_at" mode="inline" empty="Belum pernah" /></td>
                <td>
                    <div class="flex justify-end gap-1">
                        <button type="button" class="btn btn-ghost btn-icon"
                                aria-label="Ubah kartu {{ $card->name }}"
                                x-on:click="$dispatch('open-modal', {
                                    name: 'card-form',
                                    mode: 'edit',
                                    data: @js([
                                        'id' => $card->id,
                                        'uid' => $card->uid,
                                        'name' => $card->name,
                                        'role' => $card->role,
                                        'active' => $active,
                                    ])
                                })">
                            <x-icon name="edit" :size="18" />
                        </button>

                        <button type="button"
                                class="btn btn-ghost btn-icon hover:bg-bad-50! hover:text-bad-700!"
                                aria-label="Hapus kartu {{ $card->name }}"
                                x-on:click="$dispatch('confirm-delete', {
                                    url: @js(route('cards.destroy', $card->id, false)),
                                    label: @js('Kartu ' . $card->name),
                                    note: 'Kartu langsung tidak bisa membuka pintu. Untuk menonaktifkan sementara, pilih Ubah lalu blokir kartu.'
                                })">
                            <x-icon name="trash" :size="18" />
                        </button>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>
@endsection

@push('modals')
    <x-modal name="card-form" size="xl">
        <form method="POST"
              enctype="multipart/form-data"
              x-bind:action="action"
              x-on:submit="guard($event)"
              x-data="crudForm({
                  name: 'card-form',
                  storeUrl: @js(route('cards.store', [], false)),
                  updateUrl: @js(route('cards.update', '__ID__', false)),
                  defaults: {
                      uid: '',
                      name: '',
                      role: 'teknisi',
                      active: true,
                      template_id: '',
                  },
                  old: @js(old() ?: null),
                  reopen: @js($errors->any()),
              })"
              x-on:open-modal.window="open($event.detail)"
              x-on:rfid-captured="form.uid = $event.detail">
            @csrf
            <template x-if="editing">
                <input type="hidden" name="_method" value="PUT">
            </template>
            <input type="hidden" name="_editing" x-bind:value="editing ?? ''">

            <header class="modal-head">
                <h2 class="modal-title" x-text="editing ? 'Ubah kartu RFID' : 'Daftarkan kartu RFID'"></h2>
                <x-modal-close name="card-form" />
            </header>

            <div class="modal-body">
                <div
                    x-data="rfidCardEditor({
                        templates: @js($templates->map(fn ($template) => [
                            'id' => $template->id,
                            'name' => $template->name,
                            'image' => asset('storage/' . $template->image_path),
                            'layout' => $template->layout,
                        ])->values()->all())
                    })"
                    x-init="sync(form)"
                    x-effect="sync(form)"
                    class="grid gap-6 lg:grid-cols-2"
                >
                    <section x-show="!editing" class="min-w-0">
                        <h3 class="font-semibold text-ink-900">Pratinjau kartu</h3>
                        <p class="mb-3 text-sm text-ink-500">
                            Pilih template dan foto. Double-click area foto untuk menyesuaikan crop.
                        </p>

                        <div x-ref="card"
                             class="relative w-full overflow-hidden rounded-xl border border-concrete-300 bg-ink-900"
                             x-bind:style="`aspect-ratio: ${ratio}`">
                            <template x-if="selectedTemplate">
                                <img x-bind:src="selectedTemplate.image"
                                     x-bind:alt="selectedTemplate.name"
                                     x-on:load="setRatio($event.target)"
                                     class="absolute inset-0 h-full w-full object-fill">
                            </template>

                            <div x-show="selectedTemplate"
                                 x-cloak
                                 class="absolute overflow-hidden border-2 border-dashed border-white/80"
                                 x-bind:class="cropEditing ? 'ring-4 ring-yellow-400/70' : ''"
                                 x-bind:style="photoFrameStyle()"
                                 x-on:dblclick="toggleCrop()"
                                 x-on:pointerdown="startCropDrag($event)"
                                 x-on:pointermove="moveCrop($event)"
                                 x-on:pointerup="stopCropDrag($event)"
                                 x-on:pointercancel="stopCropDrag($event)"
                                 x-bind:title="cropEditing ? 'Seret foto untuk mengatur crop' : 'Double-click untuk mengatur foto'">
                                <img x-show="photoUrl"
                                     x-bind:src="photoUrl"
                                     x-bind:style="cropImageStyle()"
                                     alt="Foto pemilik kartu"
                                     class="pointer-events-none absolute inset-0 h-full w-full object-cover">

                                <div x-show="!photoUrl"
                                     class="absolute inset-0 grid place-items-center bg-black/10 p-2 text-center text-xs text-white [text-shadow:0_1px_3px_#000]">
                                    Area foto
                                </div>

                                <div x-show="photoUrl && !cropEditing"
                                     class="pointer-events-none absolute inset-x-0 bottom-0 bg-black/55 px-1 py-1 text-center text-[10px] text-white">
                                    Double-click untuk atur foto
                                </div>

                                <div x-show="cropEditing"
                                     class="pointer-events-none absolute inset-x-0 bottom-0 bg-black/65 px-1 py-1 text-center text-[10px] text-white">
                                    Seret foto di dalam frame, lalu double-click selesai
                                </div>
                            </div>

                            <span x-show="selectedTemplate"
                                  class="pointer-events-none absolute max-w-[52%] break-words"
                                  x-bind:style="textStyle('name')"
                                  x-text="form?.name || 'Nama pemilik'"></span>

                            <span x-show="selectedTemplate"
                                  class="pointer-events-none absolute max-w-[40%] break-words uppercase"
                                  x-bind:style="textStyle('role')"
                                  x-text="form?.role || 'Peran'"></span>

                            <div x-show="!selectedTemplate"
                                 class="absolute inset-0 grid place-items-center p-6 text-center text-sm text-white/80">
                                Pilih template untuk menampilkan pratinjau
                            </div>
                        </div>

                        <div x-show="cropEditing && photoUrl" x-cloak class="mt-4">
                            <label for="photo-zoom" class="label">
                                Zoom foto: <span x-text="Number(crop.zoom).toFixed(2) + '×'"></span>
                            </label>
                            <input id="photo-zoom" type="range" min="1" max="3" step="0.05"
                                   x-model.number="crop.zoom"
                                   x-on:input="clampCrop()"
                                   class="w-full">
                        </div>

                        <input type="hidden" name="photo_crop[x]" x-bind:value="crop.x">
                        <input type="hidden" name="photo_crop[y]" x-bind:value="crop.y">
                        <input type="hidden" name="photo_crop[zoom]" x-bind:value="crop.zoom">
                    </section>

                    <section class="min-w-0 space-y-4">
                        <div x-data="rfidCapture({ endpoint: @js(route('ajax.rfid.pending', [], false)) })"
                             x-on:close-modal.window="stop()">
                            <x-field label="UID kartu" name="uid" required>
                                <div class="flex gap-2">
                                    <input id="uid" name="uid" x-model="form.uid"
                                           required autocomplete="off" spellcheck="false"
                                           x-on:input="form.uid = form.uid.toUpperCase().replace(/[^0-9A-F]/g, '')"
                                           x-on:keydown.enter.prevent="$el.form?.querySelector('#name')?.focus()"
                                           class="input code h-11 min-w-0 flex-1 text-base tracking-wider uppercase placeholder:font-sans placeholder:normal-case placeholder:tracking-normal @error('uid') input-error @enderror"
                                           placeholder="Tap kartu atau ketik UID">

                                    <button type="button" class="btn btn-scan h-11 shrink-0"
                                            x-on:click="waiting ? stop() : start()">
                                        <span x-show="!waiting"><x-icon name="rfid" :size="18" /></span>
                                        <span x-show="waiting" class="spinner" x-cloak></span>
                                        <span x-text="waiting ? 'Batal' : 'Tunggu tap kartu'"></span>
                                    </button>
                                </div>
                            </x-field>

                            <div x-show="waiting" x-cloak
                                 class="mt-2 flex items-center gap-3 rounded-md bg-hazard-300/25 px-3 py-2.5 text-sm"
                                 role="status">
                                <span class="relative flex size-3">
                                    <span class="absolute inset-0 animate-ping rounded-full bg-hazard-500"></span>
                                    <span class="relative size-3 rounded-full bg-hazard-500"></span>
                                </span>
                                <span>
                                    Tempelkan kartu baru ke reader pintu gudang.
                                    Menunggu <b class="num" x-text="remaining"></b> detik.
                                </span>
                            </div>

                            <p class="hint" x-show="!waiting && form.uid"
                               x-text="'Format tampilan: ' + (form.uid.match(/.{1,2}/g) ?? []).join(' ')"></p>
                        </div>

                        <x-field label="Nama pemilik kartu" name="name" required>
                            <input id="name" name="name" x-model="form.name" x-ref="owner"
                                   required maxlength="80"
                                   class="input @error('name') input-error @enderror"
                                   placeholder="Rizky Pratama">
                        </x-field>

                        <fieldset>
                            <legend class="label">
                                Peran <span class="text-bad-600" aria-hidden="true">*</span>
                            </legend>

                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                @foreach (['owner' => 'Owner', 'admin' => 'Admin', 'teknisi' => 'Teknisi', 'noc' => 'NOC'] as $value => $label)
                                    <label class="flex h-10 cursor-pointer items-center justify-center rounded-md border text-[15px] font-semibold transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-in-600"
                                           x-bind:class="form.role === '{{ $value }}'
                                               ? 'border-ink-900 bg-ink-900 text-white'
                                               : 'border-concrete-300 bg-white hover:border-ink-300'">
                                        <input type="radio" name="role" value="{{ $value }}"
                                               x-model="form.role" class="sr-only">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>

                            <p class="hint" x-text="form.role === 'teknisi'
                                ? 'Pintu menunggu tap kartu Admin selama 30 detik setelah kartu Teknisi di-tap.'
                                : 'Kartu ini dapat membuka pintu langsung.'"></p>
                            @error('role')<p class="error-text">{{ $message }}</p>@enderror
                        </fieldset>

                        <div x-show="!editing" x-cloak class="space-y-4">
                            <x-field label="Template kartu" name="template_id" required>
                                <select id="template_id" name="template_id"
                                        x-model="form.template_id" required
                                        class="input @error('template_id') input-error @enderror">
                                    <option value="">Pilih template</option>
                                    @foreach ($templates as $template)
                                        <option value="{{ $template->id }}">{{ $template->name }}</option>
                                    @endforeach
                                </select>
                            </x-field>

                            <x-field label="Foto pemilik kartu" name="photo" required
                                     hint="Format JPG, PNG, atau WEBP; maksimal 5 MB.">
                                <input id="photo" name="photo" type="file"
                                       accept="image/png,image/jpeg,image/webp"
                                       required x-on:change="setPhoto($event)"
                                       class="input @error('photo') input-error @enderror">
                            </x-field>
                        </div>

                        <label class="flex items-center justify-between gap-4 rounded-md border border-concrete-300 px-3.5 py-3">
                            <span>
                                <span class="block font-semibold">Kartu aktif</span>
                                <span class="block text-sm text-ink-500">
                                    Matikan untuk memblokir kartu hilang tanpa menghapus riwayatnya.
                                </span>
                            </span>
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1"
                                   x-model="form.active" class="check size-5">
                        </label>
                    </section>
                </div>
            </div>

            <footer class="modal-foot">
                <x-button variant="secondary" x-on:click="$dispatch('close-modal', 'card-form')">
                    Batal
                </x-button>
                <x-button type="submit" loading="saving">
                    <span x-text="editing ? 'Simpan perubahan' : 'Daftarkan kartu'"></span>
                </x-button>
            </footer>
        </form>
    </x-modal>
@endpush
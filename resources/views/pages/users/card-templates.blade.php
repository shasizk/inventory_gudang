@extends('layouts.app')

@section('title', 'Template ID card')
@section('section', 'User management')

@section('content')
    @php
        $templates = [
            ['key' => 'teknisi', 'title' => 'Kartu Teknisi', 'role' => 'Teknisi', 'color' => '#c45a11'],
            ['key' => 'noc', 'title' => 'Kartu NOC', 'role' => 'NOC', 'color' => '#1d5bbf'],
            ['key' => 'admin', 'title' => 'Kartu Admin', 'role' => 'Admin', 'color' => '#0f3b35'],
        ];

        $photoFields = [
            ['label' => 'Kiri', 'model' => 'photoLeft', 'min' => 0, 'max' => 70],
            ['label' => 'Atas', 'model' => 'photoTop', 'min' => 0, 'max' => 60],
            ['label' => 'Lebar', 'model' => 'photoWidth', 'min' => 10, 'max' => 70],
            ['label' => 'Tinggi', 'model' => 'photoHeight', 'min' => 10, 'max' => 60],
        ];
    @endphp

    <div
        x-data="{
            templates: @js($templates),
            active: 'teknisi',
            side: 'front',
            photoFrame: 'circle',
            templateName: 'Kartu Teknisi',
            ownerName: 'Rizky Pratama',
            roleLabel: 'TEKNISI',
            cardNumber: 'SG-2026-014',
            photoLeft: 25,
            photoTop: 26,
            photoWidth: 44,
            photoHeight: 28,
            nameFontSize: 15,
            roleFontSize: 10,
            numberFontSize: 12,
            nameFontFamily: 'Archivo',
            roleFontFamily: 'Archivo',
            numberFontFamily: 'Martian Mono',
            nameColor: '#17251f',
            roleColor: '#ffffff',
            numberColor: '#4b5d56',
            backgroundUrl: '',
            portraitUrl: '',
            editText: '',
            message: '',

            get currentTemplate() {
                return this.templates.find(template => template.key === this.active) ?? this.templates[0];
            },

            selectTemplate(template) {
                if (!template) return;

                this.active = template.key;
                this.templateName = template.title;
                this.roleLabel = template.role.toUpperCase();
                this.message = '';
            },

            previewFile(event, property) {
                const file = event.target.files?.[0];
                if (!file) return;

                if (this[property]) URL.revokeObjectURL(this[property]);
                this[property] = URL.createObjectURL(file);
            }
        }"
    >
        <a
            href="{{ route('cards.index') }}"
            class="mb-3 inline-flex items-center gap-2 text-sm font-semibold text-ink-600 hover:text-ink-900"
        >
            <x-icon name="arrow-left" :size="16" />
            Kartu RFID
        </a>

        <x-page-header
            title="Template ID card"
            description="Atur desain, foto, dan teks. Perubahan langsung terlihat pada pratinjau kartu."
        >
            <x-slot:actions>
                <x-button
                    icon="plus"
                    type="button"
                    x-on:click="message = 'Pilih template atau unggah desain baru.'"
                >
                    Template baru
                </x-button>
            </x-slot:actions>
        </x-page-header>

        <div class="mb-4 grid w-full max-w-[860px] grid-cols-2 gap-2 sm:grid-cols-4">
            <template x-for="template in templates" :key="template.key">
                <button
                    type="button"
                    class="flex h-[80px] min-w-0 items-center gap-2 rounded-xl border bg-white px-2 py-1.5 text-left"
                    x-bind:class="active === template.key
                        ? 'border-brand-900 ring-1 ring-brand-900'
                        : 'border-concrete-200'"
                    x-on:click="selectTemplate(template)"
                >
                    <span class="flex h-9 w-6 shrink-0 flex-col overflow-hidden rounded border border-concrete-300 bg-white">
                        <span class="h-3 w-full" x-bind:style="'background-color:' + template.color"></span>
                        <span class="flex-1"></span>
                        <span class="h-1 w-full bg-concrete-100"></span>
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-xs font-semibold text-ink-900" x-text="template.title"></span>
                        <span class="block truncate text-[11px] text-ink-500" x-text="'Bawaan untuk ' + template.role"></span>
                    </span>
                </button>
            </template>

            <label class="flex h-[80px] cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-concrete-300 px-2 text-[11px] font-semibold text-ink-600 hover:bg-concrete-50">
                <x-icon name="plus" :size="16" />
                Unggah desain
                <input
                    type="file"
                    accept="image/*"
                    class="sr-only"
                    x-on:change="previewFile($event, 'backgroundUrl')"
                >
            </label>
        </div>

        <div class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(290px,.9fr)]">
            <section class="panel min-w-0 overflow-hidden">
                <header class="flex flex-wrap items-center justify-between gap-3 border-b border-concrete-100 px-4 py-3">
                    <div>
                        <h2 class="font-semibold text-ink-900" x-text="templateName"></h2>
                        <p class="text-xs text-ink-500">Pratinjau kartu ID depan dan belakang.</p>
                    </div>

                    <div class="flex rounded-lg bg-concrete-100 p-1">
                        <button
                            type="button"
                            class="rounded-md px-3 py-1.5 text-xs font-semibold"
                            x-bind:class="side === 'front' ? 'bg-white shadow-sm' : 'text-ink-500'"
                            x-on:click="side = 'front'"
                        >
                            Depan
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-3 py-1.5 text-xs font-semibold"
                            x-bind:class="side === 'back' ? 'bg-white shadow-sm' : 'text-ink-500'"
                            x-on:click="side = 'back'"
                        >
                            Belakang
                        </button>
                    </div>
                </header>

                <div
                    class="grid min-h-[380px] place-items-center bg-concrete-50 p-5"
                    style="background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 12px 12px"
                >
                    <div class="relative h-[300px] w-[190px]">
                        <article
                            x-show="side === 'front'"
                            class="absolute inset-0 overflow-hidden rounded-xl border border-concrete-200 bg-white shadow-sm"
                        >
                            <div
                                class="absolute inset-x-0 top-0 h-[43%] px-3.5 pt-3 text-left text-white"
                                x-bind:style="backgroundUrl
                                    ? 'background-image:url(' + backgroundUrl + ');background-size:cover;background-position:center'
                                    : 'background-color:' + currentTemplate.color"
                            >
                                <div class="flex items-center gap-1.5 text-xs font-bold leading-tight">
                                    <span class="grid size-4 place-items-center rounded bg-hazard-500 text-ink-900">
                                        <x-icon name="lock" :size="11" />
                                    </span>
                                    <span>Smart Gudang</span>
                                </div>
                                <p class="mt-0.5 truncate text-[10px] opacity-90">[NAMA SEKOLAH] · Lab TKJ</p>
                            </div>

                            <div
                                class="absolute z-10 grid place-items-center overflow-hidden border-4 border-white bg-[#e8eae6] shadow-xs"
                                x-bind:class="{
                                    'rounded-full': photoFrame === 'circle',
                                    'rounded-none': photoFrame === 'square',
                                    'rounded-2xl': photoFrame === 'rounded'
                                }"
                                x-bind:style="'left:' + photoLeft + '%;top:' + photoTop + '%;width:' + photoWidth + '%;height:' + photoHeight + '%'"
                            >
                                <template x-if="portraitUrl">
                                    <img
                                        x-bind:src="portraitUrl"
                                        alt="Foto pemilik kartu"
                                        class="size-full object-cover object-center"
                                    >
                                </template>
                                <template x-if="!portraitUrl">
                                    <x-icon name="users" :size="30" class="text-ink-500" />
                                </template>
                            </div>

                            <strong
                                class="absolute z-10 truncate text-center font-bold leading-snug"
                                x-bind:style="'left:10%;top:65%;width:80%;font-size:' + nameFontSize + 'px;font-family:' + nameFontFamily + ';color:' + nameColor"
                                x-text="ownerName"
                            ></strong>

                            <span
                                class="absolute z-10 inline-block -translate-x-1/2 rounded-md px-3 py-0.5 font-bold tracking-wider"
                                x-bind:style="'left:50%;top:76%;font-size:' + roleFontSize + 'px;font-family:' + roleFontFamily + ';color:' + roleColor + ';background-color:' + currentTemplate.color"
                                x-text="roleLabel"
                            ></span>

                            <span
                                class="absolute z-10 -translate-x-1/2"
                                x-bind:style="'left:50%;top:85%;font-size:' + numberFontSize + 'px;font-family:' + numberFontFamily + ';color:' + numberColor"
                                x-text="cardNumber"
                            ></span>

                            <div
                                class="absolute inset-x-0 bottom-0 h-2.5"
                                style="background: repeating-linear-gradient(135deg, #18181b 0 6px, #facc15 6px 12px)"
                            ></div>
                        </article>

                        <article
                            x-show="side === 'back'"
                            x-cloak
                            class="absolute inset-0 flex flex-col justify-between overflow-hidden rounded-xl border border-concrete-200 bg-white p-3.5 shadow-sm"
                        >
                            <div class="space-y-2.5 text-left">
                                <div>
                                    <p class="text-[11px] font-bold text-ink-900">Akses</p>
                                    <p class="mt-0.5 text-[10px] leading-snug text-ink-600">
                                        Gudang TKJ. Pintu terbuka setelah tap kartu ini lalu tap kartu Admin.
                                    </p>
                                </div>
                                <div>
                                    <p class="text-[11px] font-bold text-ink-900">Ketentuan</p>
                                    <p class="mt-0.5 text-[10px] leading-snug text-ink-600">
                                        Kartu bersifat pribadi dan tidak boleh dipinjamkan.
                                    </p>
                                </div>
                            </div>

                            <div class="pt-2 text-center">
                                <div
                                    class="mx-auto h-9 w-full max-w-[146px]"
                                    style="background: repeating-linear-gradient(90deg, #18181b 0 2px, transparent 2px 3.5px, #18181b 3.5px 4.5px, transparent 4.5px 7px)"
                                ></div>
                                <span
                                    class="mt-1 block font-semibold"
                                    x-bind:style="'font-size:' + numberFontSize + 'px;font-family:' + numberFontFamily + ';color:' + numberColor"
                                    x-text="cardNumber"
                                ></span>
                            </div>
                        </article>
                    </div>
                </div>

                <p class="border-t border-concrete-100 px-4 py-3 text-xs text-ink-500">
                    Ukuran cetak CR80 (54 × 85,6 mm). Pengaturan langsung diterapkan pada preview.
                </p>
            </section>

            <section class="panel min-w-0 overflow-hidden">
                <header class="border-b border-concrete-100 px-4 py-3">
                    <h2 class="font-semibold text-ink-900">Pengaturan</h2>
                </header>

                <div class="space-y-4 p-4">
                    <label class="block">
                        <span class="label">Nama template</span>
                        <input type="text" x-model="templateName" class="input">
                    </label>

                    <label class="block">
                        <span class="label">Dipakai untuk peran</span>
                        <select
                            class="input"
                            x-model="active"
                            x-on:change="selectTemplate(templates.find(template => template.key === active))"
                        >
                            <template x-for="template in templates" :key="template.key">
                                <option x-bind:value="template.key" x-text="template.role"></option>
                            </template>
                        </select>
                    </label>

                    <div>
                        <span class="label">Bingkai foto</span>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                x-bind:class="photoFrame === 'circle' && 'ring-2 ring-brand-900'"
                                x-on:click="photoFrame = 'circle'"
                            >
                                Lingkaran
                            </button>
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                x-bind:class="photoFrame === 'square' && 'ring-2 ring-brand-900'"
                                x-on:click="photoFrame = 'square'"
                            >
                                Kotak
                            </button>
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                x-bind:class="photoFrame === 'rounded' && 'ring-2 ring-brand-900'"
                                x-on:click="photoFrame = 'rounded'"
                            >
                                Sudut bulat
                            </button>
                        </div>
                    </div>

                    <label class="block">
                        <span class="label">Foto pemilik</span>
                        <input
                            x-ref="photoInput"
                            type="file"
                            accept="image/*"
                            class="input"
                            x-on:change="previewFile($event, 'portraitUrl')"
                        >
                    </label>

                    <div>
                        <p class="label">Posisi dan ukuran foto</p>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($photoFields as $field)
                                <label class="flex items-center justify-between rounded-lg border border-concrete-200 px-2.5 py-2">
                                    <span class="text-xs text-ink-600">{{ $field['label'] }}</span>
                                    <span class="flex items-center gap-1">
                                        <input
                                            type="number"
                                            min="{{ $field['min'] }}"
                                            max="{{ $field['max'] }}"
                                            x-model.number="{{ $field['model'] }}"
                                            class="w-12 border-0 bg-transparent p-0 text-right text-xs font-semibold outline-none focus:ring-0"
                                        >
                                        <span class="text-xs text-ink-500">%</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="space-y-2">
                        <h3 class="label">Teks</h3>

                        <div class="divide-y divide-concrete-200 rounded-lg border border-concrete-200">
                            <div class="p-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span
                                            class="size-4 shrink-0 rounded-sm border border-concrete-300"
                                            x-bind:style="'background-color:' + nameColor"
                                        ></span>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-ink-900">Nama</p>
                                            <p class="truncate text-[11px] text-ink-500">
                                                <span x-text="nameFontFamily"></span> ·
                                                <span x-text="nameFontSize"></span> px
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-ghost btn-icon btn-sm"
                                        aria-label="Atur teks nama"
                                        x-on:click="editText = editText === 'name' ? '' : 'name'"
                                    >
                                        <x-icon name="edit" :size="16" />
                                    </button>
                                </div>

                                <div x-show="editText === 'name'" x-cloak class="mt-3 grid grid-cols-2 gap-2">
                                    <label class="col-span-2">
                                        <span class="sr-only">Teks nama</span>
                                        <input type="text" x-model="ownerName" class="input" placeholder="Nama">
                                    </label>
                                    <label>
                                        <span class="mb-1 block text-xs text-ink-600">Font</span>
                                        <select x-model="nameFontFamily" class="input">
                                            <option value="Archivo">Archivo</option>
                                            <option value="Martian Mono">Martian Mono</option>
                                            <option value="Arial">Arial</option>
                                        </select>
                                    </label>
                                    <label>
                                        <span class="mb-1 block text-xs text-ink-600">Ukuran (px)</span>
                                        <input type="number" min="8" max="32" x-model.number="nameFontSize" class="input">
                                    </label>
                                    <label class="col-span-2 flex items-center justify-between text-xs text-ink-600">
                                        Warna teks
                                        <input type="color" x-model="nameColor" class="size-9 cursor-pointer rounded border-0 bg-transparent p-0">
                                    </label>
                                </div>
                            </div>

                            <div class="p-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span
                                            class="size-4 shrink-0 rounded-sm border border-concrete-300"
                                            x-bind:style="'background-color:' + roleColor"
                                        ></span>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-ink-900">Peran</p>
                                            <p class="truncate text-[11px] text-ink-500">
                                                <span x-text="roleFontFamily"></span> ·
                                                <span x-text="roleFontSize"></span> px
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-ghost btn-icon btn-sm"
                                        aria-label="Atur teks peran"
                                        x-on:click="editText = editText === 'role' ? '' : 'role'"
                                    >
                                        <x-icon name="edit" :size="16" />
                                    </button>
                                </div>

                                <div x-show="editText === 'role'" x-cloak class="mt-3 grid grid-cols-2 gap-2">
                                    <label class="col-span-2">
                                        <span class="sr-only">Teks peran</span>
                                        <input type="text" x-model="roleLabel" class="input" placeholder="Peran">
                                    </label>
                                    <label>
                                        <span class="mb-1 block text-xs text-ink-600">Font</span>
                                        <select x-model="roleFontFamily" class="input">
                                            <option value="Archivo">Archivo</option>
                                            <option value="Martian Mono">Martian Mono</option>
                                            <option value="Arial">Arial</option>
                                        </select>
                                    </label>
                                    <label>
                                        <span class="mb-1 block text-xs text-ink-600">Ukuran (px)</span>
                                        <input type="number" min="8" max="32" x-model.number="roleFontSize" class="input">
                                    </label>
                                    <label class="col-span-2 flex items-center justify-between text-xs text-ink-600">
                                        Warna teks
                                        <input type="color" x-model="roleColor" class="size-9 cursor-pointer rounded border-0 bg-transparent p-0">
                                    </label>
                                </div>
                            </div>

                            <div class="p-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span
                                            class="size-4 shrink-0 rounded-sm border border-concrete-300"
                                            x-bind:style="'background-color:' + numberColor"
                                        ></span>
                                        <div class="min-w-0">
                                            <p class="text-xs font-semibold text-ink-900">Nomor anggota</p>
                                            <p class="truncate text-[11px] text-ink-500">
                                                <span x-text="numberFontFamily"></span> ·
                                                <span x-text="numberFontSize"></span> px
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-ghost btn-icon btn-sm"
                                        aria-label="Atur teks nomor anggota"
                                        x-on:click="editText = editText === 'number' ? '' : 'number'"
                                    >
                                        <x-icon name="edit" :size="16" />
                                    </button>
                                </div>

                                <div x-show="editText === 'number'" x-cloak class="mt-3 grid grid-cols-2 gap-2">
                                    <label class="col-span-2">
                                        <span class="sr-only">Nomor anggota</span>
                                        <input type="text" x-model="cardNumber" class="input" placeholder="Nomor anggota">
                                    </label>
                                    <label>
                                        <span class="mb-1 block text-xs text-ink-600">Font</span>
                                        <select x-model="numberFontFamily" class="input">
                                            <option value="Archivo">Archivo</option>
                                            <option value="Martian Mono">Martian Mono</option>
                                            <option value="Arial">Arial</option>
                                        </select>
                                    </label>
                                    <label>
                                        <span class="mb-1 block text-xs text-ink-600">Ukuran (px)</span>
                                        <input type="number" min="8" max="32" x-model.number="numberFontSize" class="input">
                                    </label>
                                    <label class="col-span-2 flex items-center justify-between text-xs text-ink-600">
                                        Warna teks
                                        <input type="color" x-model="numberColor" class="size-9 cursor-pointer rounded border-0 bg-transparent p-0">
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <p
                        x-show="message"
                        x-cloak
                        x-text="message"
                        class="rounded-lg bg-ok-50 px-3 py-2 text-sm text-ok-700"
                        role="status"
                    ></p>

                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            x-on:click="$refs.photoInput.click()"
                        >
                            Coba dengan foto
                        </button>
                        <button
                            type="button"
                            class="btn btn-primary"
                            x-on:click="message = 'Preview template diperbarui. Perubahan belum disimpan ke database.'"
                        >
                            Simpan template
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
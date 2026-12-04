@extends('layouts.app')

@section('title', 'Template Kartu')
@section('section', 'User management')

@section('content')
    <x-page-header
        title="Template Kartu"
        description="Unggah desain dan atur posisi serta gaya foto, nama, dan peran."
    >
        <x-slot:actions>
            <x-button variant="secondary" href="{{ route('cards.index') }}">
                Kembali ke Kartu RFID
            </x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(300px,.65fr)]">
        <form method="POST"
              action="{{ route('card-templates.store') }}"
              enctype="multipart/form-data">
            @csrf

            <x-panel
                title="Upload desain"
                description="Gunakan desain tanpa nama/foto contoh, lalu atur area foto dan gaya teks."
            >
                <div class="space-y-6 p-4 sm:p-6">
                    <x-field label="Nama template" name="name" required>
                        <input id="name" name="name"
                               value="{{ old('name') }}"
                               maxlength="80" required
                               class="input @error('name') input-error @enderror"
                               placeholder="Contoh: Kartu Teknisi">
                    </x-field>

                    <x-field label="Gambar desain kartu" name="image"
                             hint="Format PNG, JPG, atau WEBP. Maksimal 5 MB."
                             required>
                        <input id="image" name="image" type="file"
                               accept="image/png,image/jpeg,image/webp"
                               required
                               class="input @error('image') input-error @enderror">
                    </x-field>

                    <div class="border-t border-concrete-200 pt-5">
                        <h3 class="font-semibold text-ink-900">Area foto</h3>
                        <p class="mt-1 text-sm text-ink-500">
                            Posisi dan ukuran area foto relatif terhadap desain.
                        </p>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <x-field label="Bentuk frame" name="layout.photo.shape" required>
                                <select name="layout[photo][shape]" class="input" required>
                                    <option value="circle" @selected(old('layout.photo.shape', 'circle') === 'circle')>Lingkaran</option>
                                    <option value="rect" @selected(old('layout.photo.shape') === 'rect')>Kotak</option>
                                </select>
                            </x-field>

                            <x-field label="Jarak dari kiri (%)" name="layout.photo.x" required>
                                <input name="layout[photo][x]" type="number" min="0" max="100"
                                       step="0.1" value="{{ old('layout.photo.x', 8) }}"
                                       required class="input">
                            </x-field>

                            <x-field label="Jarak dari atas (%)" name="layout.photo.y" required>
                                <input name="layout[photo][y]" type="number" min="0" max="100"
                                       step="0.1" value="{{ old('layout.photo.y', 18) }}"
                                       required class="input">
                            </x-field>

                            <x-field label="Lebar frame (%)" name="layout.photo.width" required>
                                <input name="layout[photo][width]" type="number" min="1" max="100"
                                       step="0.1" value="{{ old('layout.photo.width', 30) }}"
                                       required class="input">
                            </x-field>

                            <x-field label="Tinggi frame (%)" name="layout.photo.height" required>
                                <input name="layout[photo][height]" type="number" min="1" max="100"
                                       step="0.1" value="{{ old('layout.photo.height', 30) }}"
                                       required class="input">
                            </x-field>
                        </div>
                    </div>

                    @foreach (['name' => 'Nama', 'role' => 'Peran'] as $key => $label)
                        @php
                            $defaultX = $key === 'name' ? 45 : 45;
                            $defaultY = $key === 'name' ? 38 : 55;
                            $defaultSize = $key === 'name' ? 22 : 14;
                        @endphp

                        <div class="border-t border-concrete-200 pt-5">
                            <h3 class="font-semibold text-ink-900">Gaya teks: {{ $label }}</h3>
                            <p class="mt-1 text-sm text-ink-500">
                                Atur posisi dan gaya teks {{ strtolower($label) }} di atas desain.
                            </p>

                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <x-field label="Dari kiri (%)" name="layout.{{ $key }}.x" required>
                                    <input name="layout[{{ $key }}][x]" type="number"
                                           min="0" max="100" step="0.1"
                                           value="{{ old("layout.{$key}.x", $defaultX) }}"
                                           required class="input">
                                </x-field>

                                <x-field label="Dari atas (%)" name="layout.{{ $key }}.y" required>
                                    <input name="layout[{{ $key }}][y]" type="number"
                                           min="0" max="100" step="0.1"
                                           value="{{ old("layout.{$key}.y", $defaultY) }}"
                                           required class="input">
                                </x-field>

                                <x-field label="Ukuran font (px)" name="layout.{{ $key }}.font_size" required>
                                    <input name="layout[{{ $key }}][font_size]" type="number"
                                           min="8" max="64"
                                           value="{{ old("layout.{$key}.font_size", $defaultSize) }}"
                                           required class="input">
                                </x-field>

                                <x-field label="Warna teks" name="layout.{{ $key }}.color" required>
                                    <input name="layout[{{ $key }}][color]" type="color"
                                           value="{{ old("layout.{$key}.color", '#ffffff') }}"
                                           required class="input h-11 p-1">
                                </x-field>

                                <x-field label="Jenis font" name="layout.{{ $key }}.font_family" required>
                                    <select name="layout[{{ $key }}][font_family]" class="input" required>
                                        @foreach (['Barlow Semi Condensed', 'Barlow', 'Arial', 'sans-serif'] as $font)
                                            <option value="{{ $font }}"
                                                @selected(old("layout.{$key}.font_family", 'Barlow Semi Condensed') === $font)>
                                                {{ $font }}
                                            </option>
                                        @endforeach
                                    </select>
                                </x-field>

                                <x-field label="Ketebalan font" name="layout.{{ $key }}.font_weight" required>
                                    <select name="layout[{{ $key }}][font_weight]" class="input" required>
                                        @foreach ([400 => 'Normal', 500 => 'Medium', 600 => 'Semi-bold', 700 => 'Bold'] as $weight => $weightLabel)
                                            <option value="{{ $weight }}"
                                                @selected((int) old("layout.{$key}.font_weight", 700) === $weight)>
                                                {{ $weightLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                </x-field>

                                <x-field label="Perataan teks" name="layout.{{ $key }}.align" required>
                                    <select name="layout[{{ $key }}][align]" class="input" required>
                                        @foreach (['left' => 'Kiri', 'center' => 'Tengah', 'right' => 'Kanan'] as $align => $alignLabel)
                                            <option value="{{ $align }}"
                                                @selected(old("layout.{$key}.align", 'left') === $align)>
                                                {{ $alignLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                </x-field>
                            </div>
                        </div>
                    @endforeach

                    <div class="flex justify-end border-t border-concrete-200 pt-5">
                        <button type="submit" class="btn btn-primary">
                            Upload template
                        </button>
                    </div>
                </div>
            </x-panel>
        </form>

        <x-panel
            title="Template tersimpan"
            description="Desain yang dapat dipilih saat mendaftarkan kartu."
        >
            <div class="space-y-3 p-4 sm:p-6">
                @forelse ($templates as $template)
                    <div class="flex items-center gap-3 rounded-lg border border-concrete-200 p-3">
                        <img src="{{ asset('storage/' . $template->image_path) }}"
                             alt="Desain {{ $template->name }}"
                             class="h-16 w-24 rounded-md border border-concrete-200 object-cover">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-ink-900">{{ $template->name }}</p>
                            <p class="text-sm text-ink-500">Template kartu RFID</p>
                        </div>
                    </div>
                @empty
                    <div class="rounded-lg border border-dashed border-concrete-300 px-4 py-8 text-center">
                        <p class="font-semibold text-ink-700">Belum ada template</p>
                        <p class="mt-1 text-sm text-ink-500">
                            Isi formulir untuk menambahkan desain pertama.
                        </p>
                    </div>
                @endforelse
            </div>
        </x-panel>
    </div>
@endsection
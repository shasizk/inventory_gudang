@extends('layouts.app')

@section('title', 'Peminjaman Alat')
@section('section', 'Alat')

@section('content')
@php
$tools = [
['code' => 'ALT-001', 'name' => 'Tang crimping RJ45', 'location' => 'Bima · lewat 1 hari', 'status' => 'late', 'icon' => 'tool'],
['code' => 'ALT-002', 'name' => 'LAN tester', 'location' => 'Fajar · lewat 3 jam', 'status' => 'late', 'icon' => 'scan'],
['code' => 'ALT-004', 'name' => 'Multimeter digital', 'location' => 'Di rak A-02', 'status' => 'available', 'icon' => 'tool'],
['code' => 'ALT-006', 'name' => 'Fusion splicer', 'location' => 'Sinta · s.d. besok', 'status' => 'borrowed', 'icon' => 'boxes'],
['code' => 'ALT-011', 'name' => 'Optical power meter', 'location' => 'Di rak A-03', 'status' => 'available', 'icon' => 'tool'],
['code' => 'ALT-008', 'name' => 'Bor listrik', 'location' => 'Di rak B-01', 'status' => 'available', 'icon' => 'tool'],
['code' => 'ALT-009', 'name' => 'Tangga lipat 2 m', 'location' => 'Rizky · s.d. 16.00', 'status' => 'borrowed', 'icon' => 'tool'],
['code' => 'ALT-005', 'name' => 'Fiber cleaver', 'location' => 'Di rak A-04', 'status' => 'available', 'icon' => 'tool'],
['code' => 'ALT-012', 'name' => 'Laptop konfigurasi', 'location' => 'Perbaikan baterai', 'status' => 'repair', 'icon' => 'boxes'],
['code' => 'ALT-003', 'name' => 'Cable tracer', 'location' => 'Di rak A-02', 'status' => 'available', 'icon' => 'scan'],
['code' => 'ALT-010', 'name' => 'Toolkit FTTH', 'location' => 'Di rak B-02', 'status' => 'available', 'icon' => 'tool'],
['code' => 'ALT-013', 'name' => 'Helm safety', 'location' => 'Di rak C-01', 'status' => 'available', 'icon' => 'shield'],
];
@endphp

<div
    class="w-full max-w-full min-w-0 overflow-x-clip"
    x-data="{
    tools: @js($tools),
    loans: @js($loans),
    history: [],
    showHistory: false,
    loanFilter: 'all',
    selected: [],
    search: '',
    barcode: '',
    borrower: 'Rizky Pratama',
    due: 'Besok 16.00',
    note: '',
    feedback: '',
    submitted: false,

    get availableCount() {
        return this.tools.filter(tool => tool.status === 'available').length;
    },
    get borrowedCount() {
        return this.tools.filter(tool => tool.status === 'borrowed').length;
    },
    get lateCount() {
        return this.loans.filter(loan => loan.state === 'late').length;
    },
    get repairCount() {
        return this.tools.filter(tool => tool.status === 'repair').length;
    },
    get displayedLoans() {
        if (this.showHistory) return this.history;
        return this.loanFilter === 'late'
            ? this.loans.filter(loan => loan.state === 'late')
            : this.loans;
    },

    toggleTool(code) {
        this.selected = this.selected.includes(code)
            ? this.selected.filter(item => item !== code)
            : [...this.selected, code];
    },
    addScannedTool() {
        const code = this.barcode.trim().toUpperCase();
        const tool = this.tools.find(item => item.code === code);

        if (!tool) {
            this.feedback = `Kode alat ${code} tidak ditemukan.`;
        } else if (tool.status !== 'available') {
            this.feedback = `${tool.name} tidak tersedia untuk dipinjam.`;
        } else if (this.selected.includes(code)) {
            this.feedback = `${tool.name} sudah ada di daftar.`;
        } else {
            this.selected.push(code);
            this.feedback = `${tool.name} berhasil ditambahkan.`;
        }

        this.barcode = '';
    },
    addLoan() {
        const picked = this.selected
            .map(code => this.tools.find(tool => tool.code === code))
            .filter(tool => tool && tool.status === 'available');

        if (!picked.length) {
            this.feedback = 'Pilih minimal satu alat yang tersedia.';
            return;
        }

        const toolCodes = picked.map(tool => tool.code);

        this.loans.unshift({
            id: Date.now(),
            borrower: this.borrower,
            role: this.borrower === 'Fajar Nugroho' ? 'NOC' : 'Teknisi',
            items: picked.map(tool => tool.name).join(', '),
            toolCodes,
            borrowedAt: new Intl.DateTimeFormat('id-ID', {
                day: 'numeric',
                month: 'short',
                hour: '2-digit',
                minute: '2-digit'
            }).format(new Date()),
            due: this.due,
            state: 'borrowed',
            label: 'Dipinjam',
            note: this.note
        });

        picked.forEach(tool => {
            tool.status = 'borrowed';
            tool.location = `${this.borrower} · s.d. ${this.due}`;
        });

        this.selected = [];
        this.note = '';
        this.submitted = true;
        this.feedback = 'Data peminjaman ditambahkan sementara dan akan hilang saat refresh.';
    },
    returnLoan(loan) {
        loan.toolCodes.forEach(code => {
            const tool = this.tools.find(item => item.code === code);
            if (tool) {
                tool.status = 'available';
                tool.location = 'Di rak';
            }
        });

        this.history.unshift({ ...loan, state: 'returned', label: 'Dikembalikan' });
        this.loans = this.loans.filter(item => item.id !== loan.id);
    }
}" x-on:equipment-code-scanned.window="barcode = $event.detail.code; addScannedTool()">
    <x-page-header
        title="Peminjaman alat"
        description="Alat dipinjam lalu wajib kembali. Barang habis pakai seperti kabel dan konektor tetap dicatat di Barang keluar, bukan di sini.">
        <x-slot:actions>
            <x-button variant="secondary" icon="history" type="button" x-on:click="showHistory = !showHistory; loanFilter = 'all'">
                Riwayat
            </x-button>
            <x-button
                icon="plus"
                type="button"
                x-on:click="document.getElementById('form-peminjaman')?.scrollIntoView({ behavior: 'smooth' })">
                Catat peminjaman
            </x-button>
        </x-slot:actions>
    </x-page-header>

    <section class="mb-4 grid w-full max-w-full grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Ringkasan alat">
        <article class="min-w-0 rounded-[14px] border border-concrete-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-ink-500">Di rak</p>
            <p class="num mt-1 text-2xl font-bold text-ink-900" x-text="availableCount"></p>
            <p class="text-xs text-ink-500">Siap dipinjam</p>
        </article>
        <article class="min-w-0 rounded-[14px] border border-concrete-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-ink-500">Dipinjam</p>
            <p class="num mt-1 text-2xl font-bold text-in-700" x-text="borrowedCount"></p>
            <p class="text-xs text-ink-500">Masih dalam batas waktu</p>
        </article>
        <article class="min-w-0 rounded-[14px] border border-concrete-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-ink-500">Terlambat</p>
            <p class="num mt-1 text-2xl font-bold text-bad-700" x-text="lateCount"></p>
            <p class="text-xs text-ink-500">Lewat batas kembali</p>
        </article>
        <article class="min-w-0 rounded-[14px] border border-concrete-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-ink-500">Perbaikan</p>
            <p class="num mt-1 text-2xl font-bold text-ink-700" x-text="repairCount"></p>
            <p class="text-xs text-ink-500">Tidak bisa dipinjam</p>
        </article>
    </section>

    <div class="grid w-full max-w-full min-w-0 grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(300px,.98fr)]">
        <section class="panel w-full max-w-full min-w-0 overflow-hidden">
            <header class="border-b border-concrete-100 px-4 py-3.5">
                <h2 class="font-semibold text-ink-900">Papan alat</h2>
                <p class="mt-0.5 text-sm text-ink-500">
                    Seperti papan bayangan alat di bengkel: slot kosong langsung menunjukkan alat yang sedang di luar.
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-x-7 gap-y-2 text-sm text-ink-800">
                    <span class="inline-flex items-center gap-2.5">
                        <span class="size-7 shrink-0 rounded-[9px] border-2 border-concrete-300 bg-concrete-50"></span>
                        Di rak
                    </span>

                    <span class="inline-flex items-center gap-2.5">
                        <span class="size-7 shrink-0 rounded-[9px] border-2 border-dashed border-blue-600 bg-blue-50"></span>
                        Dipinjam
                    </span>

                    <span class="inline-flex items-center gap-2.5">
                        <span class="size-7 shrink-0 rounded-[9px] border-2 border-dashed border-red-600 bg-red-50"></span>
                        Terlambat
                    </span>

                    <span class="inline-flex items-center gap-2.5">
                        <span
                            class="size-7 shrink-0 rounded-[9px] border border-concrete-300"
                            style="background: repeating-linear-gradient(135deg, #cbd5e1 0 3px, #fff 3px 7px)"></span>
                        Perbaikan
                    </span>
                </div>
            </header>

            <div class="grid grid-cols-1 gap-2.5 p-3 min-[380px]:grid-cols-2 sm:grid-cols-3 xl:grid-cols-4">
                <template x-for="tool in tools" :key="tool.code">
                    <button
                        type="button"
                        class="min-w-0 rounded-xl border p-3 text-left transition"
                        x-show="!search || (tool.code + ' ' + tool.name).toLowerCase().includes(search.toLowerCase())"
                        x-bind:disabled="tool.status !== 'available'"
                        x-bind:aria-pressed="selected.includes(tool.code)"
                        x-bind:class="{
                                'border-blue-400 bg-blue-50 ring-1 ring-blue-200': selected.includes(tool.code),
                                'border-bad-200 bg-bad-50': !selected.includes(tool.code) && tool.status === 'late',
                                'border-in-200 bg-in-50': !selected.includes(tool.code) && tool.status === 'borrowed',
                                'border-warn-200 bg-warn-50': tool.status === 'repair',
                                'border-concrete-200 bg-concrete-50 hover:border-brand-300': !selected.includes(tool.code) && tool.status === 'available'
                            }"
                        x-on:click="if (tool.status === 'available') toggleTool(tool.code)">
                        <div class="flex items-center justify-between gap-2">
                            <x-icon name="tool" :size="17" class="shrink-0 text-ink-600" />
                            <span class="font-mono text-[11px] text-ink-600" x-text="tool.code"></span>
                        </div>
                        <p class="mt-2 truncate text-sm font-semibold text-ink-900" x-text="tool.name"></p>
                        <p
                            class="mt-1 truncate text-xs"
                            x-bind:class="{
                                    'text-bad-700': tool.status === 'late',
                                    'text-in-700': tool.status === 'borrowed',
                                    'text-warn-700': tool.status === 'repair',
                                    'text-ink-500': tool.status === 'available'
                                }"
                            x-text="tool.location"></p>
                    </button>
                </template>
            </div>
        </section>

        <section id="form-peminjaman" class="panel w-full max-w-full min-w-0 overflow-hidden">
            <header class="border-b border-concrete-100 px-4 py-3.5">
                <h2 class="font-semibold text-ink-900">Catat peminjaman</h2>
            </header>

            <form class="space-y-4 p-4" x-on:submit.prevent="addLoan()">
                <div>
                    <label for="borrower" class="mb-2 block text-sm font-semibold text-ink-800">
                        <span class="mr-1 inline-grid size-5 place-items-center rounded-full bg-brand-900 text-xs text-white">1</span>
                        Peminjam
                    </label>
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-concrete-50 p-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-hazard-100 text-xs font-bold text-hazard-800">RP</span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-ink-900" x-text="borrower"></p>
                                <p class="text-xs text-ink-500">Teknisi · terbaca dari tap kartu</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm shrink-0"
                            x-on:click="borrower = borrower === 'Rizky Pratama' ? 'Fajar Nugroho' : 'Rizky Pratama'">
                            Ganti
                        </button>
                    </div>
                </div>

                <div>
                    <label for="barcode-alat" class="mb-2 block text-sm font-semibold text-ink-800">
                        <span class="mr-1 inline-grid size-5 place-items-center rounded-full bg-brand-900 text-xs text-white">2</span>
                        Scan alat yang dibawa
                    </label>
                    <div class="flex gap-2">
                        <input
                            id="barcode-alat"
                            type="text"
                            x-model="barcode"
                            x-on:keydown.enter.prevent="addScannedTool()"
                            class="input min-w-0 flex-1"
                            placeholder="Scan atau ketik kode alat"
                            autocomplete="off">
                        <button
                            type="button"
                            class="btn btn-scan btn-icon shrink-0"
                            aria-label="Buka kamera"
                            title="Buka kamera"
                            x-on:click="$dispatch('open-tool-camera')">
                            <x-icon name="camera" :size="18" />
                        </button>
                    </div>

                    <p x-show="feedback" x-text="feedback" class="mt-2 text-xs text-ink-600"></p>

                    <div class="mt-2 space-y-2">
                        <template x-for="code in selected" :key="code">
                            <div class="flex items-center justify-between gap-3 rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-900">
                                <span class="min-w-0 truncate">
                                    <strong class="mr-1 font-mono text-xs" x-text="code"></strong>
                                    <span x-text="tools.find(tool => tool.code === code)?.name ?? code"></span>
                                </span>
                                <button
                                    type="button"
                                    class="shrink-0 text-ink-500 hover:text-bad-700"
                                    x-on:click="toggleTool(code)"
                                    aria-label="Hapus alat dari daftar">
                                    &times;
                                </button>
                            </div>
                        </template>
                        <p x-show="selected.length === 0" class="text-xs text-ink-500">
                            Pilih alat dari papan atau scan kodenya.
                        </p>
                    </div>

                    <p class="mt-2 rounded-lg bg-bad-50 px-3 py-2 text-xs text-bad-700">
                        Kabel UTP Cat6 adalah barang habis pakai, catat di Barang keluar.
                    </p>
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-ink-800">
                        <span class="mr-1 inline-grid size-5 place-items-center rounded-full bg-brand-900 text-xs text-white">3</span>
                        Batas kembali
                    </label>
                    <div class="grid grid-cols-3 gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="due = 'Hari ini 16.00'">Hari ini 16.00</button>
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="due = 'Besok 16.00'">Besok 16.00</button>
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="due = 'Pilih waktu'">Pilih...</button>
                    </div>
                    <p class="mt-2 text-xs text-ink-500">Batas dipilih: <span class="font-semibold text-ink-800" x-text="due"></span></p>
                    <input
                        type="text"
                        x-model="note"
                        class="input mt-2"
                        placeholder="Keperluan, mis. pasang ODP Blok C">
                </div>

                <p
                    x-show="submitted"
                    x-cloak
                    class="rounded-lg bg-warn-50 px-3 py-2 text-sm text-warn-700"
                    role="status">
                    Data peminjaman ditambahkan sementara dan akan hilang saat refresh.
                </p>

                <button type="submit" class="btn btn-primary w-full">
                    Simpan peminjaman · <span x-text="selected.length"></span> alat
                </button>
            </form>
        </section>
    </div>

    <section class="panel mt-4 w-full max-w-full min-w-0 overflow-hidden">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-concrete-100 px-4 py-3.5">
            <h2 class="font-semibold text-ink-900" x-text="showHistory ? 'Riwayat peminjaman' : 'Sedang dipinjam'"></h2>

            <div class="flex items-center gap-1 rounded-xl bg-concrete-100 p-1">
                <button
                    type="button"
                    class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-ink-800 shadow-sm"
                    x-on:click="showHistory = false; loanFilter = 'all'">
                    Semua · <span x-text="loans.length"></span>
                </button>
                <button
                    type="button"
                    class="rounded-lg px-3 py-2 text-sm font-semibold text-bad-700 hover:bg-white"
                    x-on:click="showHistory = false; loanFilter = 'late'">
                    Terlambat · <span x-text="lateCount"></span>
                </button>
                <button
                    type="button"
                    class="rounded-lg px-3 py-2 text-sm font-semibold text-ink-600 hover:bg-white"
                    x-on:click="showHistory = !showHistory; loanFilter = 'all'">
                    Riwayat
                </button>
            </div>
        </header>

        <div class="w-full max-w-full overflow-x-auto">
            <table class="tbl min-w-[850px]">
                <thead>
                    <tr>
                        <th>Peminjam</th>
                        <th>Alat</th>
                        <th>Dipinjam</th>
                        <th>Batas kembali</th>
                        <th>Status</th>
                        <th><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="loan in displayedLoans" :key="loan.id">
                        <tr>
                            <td>
                                <div class="font-semibold text-ink-900" x-text="loan.borrower"></div>
                                <div class="text-xs text-ink-500" x-text="loan.role"></div>
                            </td>
                            <td class="whitespace-normal" x-text="loan.items"></td>
                            <td class="whitespace-nowrap" x-text="loan.borrowedAt"></td>
                            <td class="whitespace-nowrap" x-text="loan.due"></td>
                            <td>
                                <span
                                    class="inline-flex rounded-md px-2 py-1 text-xs font-semibold"
                                    x-bind:class="{
                                    'bg-bad-50 text-bad-700': loan.state === 'late',
                                    'bg-warn-50 text-warn-700': loan.state === 'due',
                                    'bg-in-50 text-in-700': loan.state === 'borrowed',
                                    'bg-concrete-100 text-ink-700': loan.state === 'returned'
                                }"
                                    x-text="loan.label"></span>
                                <p
                                    x-show="loan.note"
                                    class="mt-1 max-w-xs text-xs text-bad-700"
                                    x-text="loan.note"></p>
                            </td>
                            <td class="text-right">
                                <button
                                    type="button"
                                    class="btn btn-secondary btn-sm whitespace-nowrap"
                                    x-show="!showHistory"
                                    x-on:click="returnLoan(loan)">
                                    Proses pengembalian
                                </button>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="displayedLoans.length === 0">
                        <td colspan="6" class="py-8 text-center text-sm text-ink-500">
                            Belum ada data peminjaman.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</div>

<template x-teleport="body">
    <div
        x-data="toolCamera()"
        x-on:open-tool-camera.window="open()"
        x-show="visible"
        x-cloak
        class="fixed inset-0 z-[80] flex items-center justify-center overflow-hidden bg-ink-950/70 p-3 sm:p-4"
        role="dialog"
        aria-modal="true"
        aria-label="Scan kode alat">
        <section class="flex max-h-[calc(100dvh-1.5rem)] w-full max-w-[420px] min-w-0 flex-col overflow-hidden rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-concrete-100 px-4 py-3">
                <h3 class="text-sm font-semibold text-ink-900">Scan Kode Alat</h3>
                <button type="button" class="rounded-lg p-1 text-ink-500 hover:bg-concrete-100 hover:text-ink-800"
                    aria-label="Tutup" x-on:click="close()">&times;</button>
            </div>

            <div class="relative w-full min-h-0 shrink overflow-hidden bg-ink-950 aspect-[4/3] max-h-[55dvh]">
                <video x-ref="video" class="absolute inset-0 block h-full w-full object-cover"
                    style="transform: none; -webkit-transform: none"
                    autoplay muted playsinline></video>

                <div class="pointer-events-none absolute inset-0 grid place-items-center p-6">
                    <p class="absolute top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-ink-950/60 px-3 py-1 text-xs text-white">
                        Arahkan barcode alat ke dalam bingkai
                    </p>

                    <div class="relative aspect-square w-3/5 max-w-[14rem]">
                        @foreach ([
                        'top-0 left-0 border-t-4 border-l-4 rounded-tl-xl',
                        'top-0 right-0 border-t-4 border-r-4 rounded-tr-xl',
                        'bottom-0 left-0 border-b-4 border-l-4 rounded-bl-xl',
                        'bottom-0 right-0 border-b-4 border-r-4 rounded-br-xl',
                        ] as $corner)
                        <span class="absolute size-9 border-hazard-500 {{ $corner }}"></span>
                        @endforeach

                        <span class="cam-laser absolute inset-x-2 h-0.5 rounded bg-hazard-500 shadow-[0_0_12px_2px_rgb(255_194_14/0.6)]"></span>
                    </div>
                </div>

                <p x-show="starting" x-cloak
                    class="absolute inset-x-3 bottom-3 rounded-lg bg-ink-950/75 px-3 py-2 text-center text-xs text-white">
                    Membuka kamera...
                </p>
                <p x-show="error" x-cloak x-text="error" role="alert"
                    class="absolute inset-x-3 bottom-3 rounded-lg bg-bad-700/90 px-3 py-2 text-center text-xs text-white"></p>
            </div>

            <p class="px-4 py-3 text-xs leading-relaxed text-ink-600 sm:text-sm">
                Arahkan barcode alat ke dalam bingkai. Kode yang terbaca akan ditambahkan ke daftar.
            </p>

            <div class="flex justify-end gap-2 border-t border-concrete-200 px-4 py-3">
                <button type="button" class="btn btn-secondary" x-on:click="close()">Batal scan</button>
            </div>
        </section>
    </div>
</template>
@endsection
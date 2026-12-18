@extends('layouts.app')

@section('title', 'Peminjaman Alat')
@section('section', 'Alat')

@section('content')
<div
    class="w-full max-w-full min-w-0 overflow-x-clip"
    x-data="{
    memberLookupUrl: @js(route('ajax.rfid.barcode-lookup')),
    borrowingStoreUrl: @js(route('peminjaman.store')),
    borrowingReturnUrlTemplate: @js(route('peminjaman.return', ['borrowing' => '__BORROWING_ID__'])),
    tools: @js($tools ?? []),
    loans: @js($loans ?? []),
    history: @js($history ?? []),
    showHistory: false,
    loanFilter: 'all',
    selected: [],
    search: '',
    barcode: '',
    borrower: '',
    members: @js($members ?? []),
    selectedMemberNumber: '',
    memberNumber: '',
    memberRole: '',
    memberBarcode: '',
    memberError: '',
    dueAt: '',
    note: '',
    feedback: '',
    submitted: false,
    returningLoan: null,
    returnSerials: [],
    returnMemberBarcode: '',
    returnMemberName: '',
    returnMemberError: '',
    processingReturn: false,

    init() {
        this.setDueTomorrow();
    },

    pad(value) {
        return String(value).padStart(2, '0');
    },

    formatDateTimeLocal(date) {
        return `${date.getFullYear()}-${this.pad(date.getMonth() + 1)}-${this.pad(date.getDate())}T${this.pad(date.getHours())}:${this.pad(date.getMinutes())}`;
    },

    selectMember(memberNumber) {
        const member = this.members.find(
            item => item.member_number === memberNumber
        );

        if (!member) {
            this.borrower = '';
            this.memberNumber = '';
            this.memberRole = '';
            return;
        }

        this.selectedMemberNumber = member.member_number;
        this.borrower = member.name;
        this.memberNumber = member.member_number;
        this.memberRole = member.role;
        this.memberError = '';
    },

    setDueToday() {
        const date = new Date();
        date.setHours(16, 0, 0, 0);

        if (date <= new Date()) {
            date.setDate(date.getDate() + 1);
        }

        this.dueAt = this.formatDateTimeLocal(date);
    },

    setDueTomorrow() {
        const date = new Date();
        date.setDate(date.getDate() + 1);
        date.setHours(16, 0, 0, 0);
        this.dueAt = this.formatDateTimeLocal(date);
    },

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

    async lookupMember() {
        const barcode = this.memberBarcode.trim();

        if (!barcode) {
            this.memberError = 'Scan barcode anggota terlebih dahulu.';
            return;
        }

        try {
            const response = await fetch(this.memberLookupUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                },
                body: JSON.stringify({ barcode }),
            });

            const data = await response.json();

            if (!response.ok) {
                this.borrower = '';
                this.memberNumber = '';
                this.memberRole = '';
                this.selectedMemberNumber = '';
                throw new Error(data.message || 'Nama tidak terdaftar.');
            }

            this.borrower = data.member.name;
            this.memberNumber = data.member.member_number;
            this.memberRole = data.member.role;
            this.selectedMemberNumber = data.member.member_number;
            this.memberError = '';
        } catch (error) {
            this.memberError = error instanceof Error
                ? error.message
                : 'Pencarian anggota gagal.';
        } finally {
            this.memberBarcode = '';
        }
    },

    beginReturn(loan) {
        this.returningLoan = loan;
        this.returnSerials = [...loan.toolCodes];
        this.returnMemberBarcode = '';
        this.returnMemberName = '';
        this.returnMemberError = '';
    },

    closeReturn() {
        if (this.processingReturn) return;
        this.returningLoan = null;
        this.returnSerials = [];
        this.returnMemberBarcode = '';
        this.returnMemberName = '';
        this.returnMemberError = '';
    },

    async lookupReturnMember() {
        const barcode = this.returnMemberBarcode.trim();

        this.returnMemberName = '';

        if (!barcode) {
            this.returnMemberError = 'Scan barcode anggota peminjam terlebih dahulu.';
            return;
        }

        try {
            const data = await this.requestJson(
                this.memberLookupUrl,
                'POST',
                { barcode }
            );

            if (data.member.member_number !== this.returningLoan?.memberNumber) {
                throw new Error('Barcode anggota tidak sesuai dengan peminjam.');
            }

            this.returnMemberName = data.member.name;
            this.returnMemberError = '';
        } catch (error) {
            this.returnMemberError = error instanceof Error
                ? error.message
                : 'Verifikasi barcode anggota gagal.';
        }
    },

    async submitReturn() {
        if (!this.returnMemberName) {
            this.returnMemberError = 'Scan barcode anggota peminjam terlebih dahulu.';
            return;
        }

        if (!this.returnSerials.length) {
            this.returnMemberError = 'Pilih minimal satu barang yang dikembalikan.';
            return;
        }

        this.processingReturn = true;

        const url = this.borrowingReturnUrlTemplate
            .replace('__BORROWING_ID__', this.returningLoan.id);

        try {
            await this.requestJson(url, 'PUT', {
                member_barcode: this.returnMemberBarcode,
                serials: this.returnSerials,
            });
            window.location.reload();
        } catch (error) {
            this.returnMemberError = error instanceof Error
                ? error.message
                : 'Pengembalian gagal diproses.';
            this.processingReturn = false;
        }
    },

    async requestJson(url, method = 'GET', body = null) {
        const options = {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
            },
        };

        if (body !== null) {
            options.body = JSON.stringify(body);
        }

        const response = await fetch(url, options);
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = Object.values(data.errors ?? {}).flat()[0];
            throw new Error(firstError || data.message || 'Permintaan gagal.');
        }

        return data;
    },

    async addLoan() {
        if (!this.memberNumber) {
            this.feedback = 'Pilih atau scan anggota terlebih dahulu.';
            return;
        }

        const serials = this.selected.filter(code =>
            this.tools.some(tool => tool.code === code && tool.status === 'available')
        );

        if (!serials.length) {
            this.feedback = 'Pilih minimal satu alat yang tersedia.';
            return;
        }

        if (!this.dueAt) {
            this.feedback = 'Pilih batas pengembalian.';
            return;
        }

        const due = new Date(this.dueAt);

        if (Number.isNaN(due.getTime()) || due <= new Date()) {
            this.feedback = 'Batas pengembalian harus di masa mendatang.';
            return;
        }

        try {
            await this.requestJson(
                this.borrowingStoreUrl,
                'POST',
                {
                    member_number: this.memberNumber,
                    serials,
                    due_at: due.toISOString(),
                    note: this.note,
                }
            );

            window.location.reload();
        } catch (error) {
            this.feedback = error instanceof Error
                ? error.message
                : 'Peminjaman gagal disimpan.';
        }
    },

}"
    x-on:equipment-code-scanned.window="barcode = $event.detail.code; addScannedTool()"
    x-on:member-barcode-scanned.window="
        if (returningLoan) {
            returnMemberBarcode = $event.detail.code;
            lookupReturnMember();
        } else {
            memberBarcode = $event.detail.code;
            lookupMember();
        }">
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
            <p class="text-xs font-medium text-ink-700" x-text="repairCount"></p>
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
                            'border-in-200 bg-in-50': !selected.includes(tool.code) && tool.status === 'borrowed',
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
                                'text-in-700': tool.status === 'borrowed',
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
                    <label class="mb-2 block text-sm font-semibold text-ink-800">
                        <span class="mr-1 inline-grid size-5 place-items-center rounded-full bg-brand-900 text-xs text-white">1</span>
                        Peminjam
                    </label>
                    <div class="rounded-xl bg-concrete-50 p-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-hazard-100 text-xs font-bold text-hazard-800">RP</span>
                            <div class="min-w-0">
                                <p
                                    class="truncate text-sm font-semibold text-ink-900"
                                    x-text="borrower || 'Scan barcode anggota'">
                                </p>
                                <p
                                    class="text-xs text-ink-500"
                                    x-text="memberNumber
                                        ? memberNumber + ' · ' + memberRole
                                        : 'Nama dan ID anggota muncul setelah barcode dipindai'">
                                </p>
                            </div>
                        </div>

                        <div class="mt-3">
                            <label class="mb-1 block text-xs font-semibold text-ink-600">
                                Pilih anggota manual
                            </label>
                            <select
                                x-model="selectedMemberNumber"
                                x-on:change="selectMember(selectedMemberNumber)"
                                class="input w-full">
                                <option value="">Pilih anggota...</option>
                                <template x-for="member in members" :key="member.member_number">
                                    <option
                                        x-bind:value="member.member_number"
                                        x-text="member.name + ' · ' + member.member_number">
                                    </option>
                                </template>
                            </select>
                        </div>

                        <div class="mt-2 flex gap-2">
                            <input
                                type="text"
                                x-model="memberBarcode"
                                x-on:keydown.enter.prevent="lookupMember()"
                                class="input min-w-0 flex-1"
                                placeholder="Scan barcode anggota"
                                autocomplete="off">

                            <button
                                type="button"
                                class="btn btn-secondary"
                                x-on:click="$dispatch('open-member-camera')">
                                Kamera
                            </button>
                        </div>

                        <p
                            x-show="memberError"
                            x-text="memberError"
                            class="mt-2 text-sm text-bad-700">
                        </p>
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
                </div>

                <div>
                    <label for="due-at" class="mb-2 block text-sm font-semibold text-ink-800">
                        <span class="mr-1 inline-grid size-5 place-items-center rounded-full bg-brand-900 text-xs text-white">3</span>
                        Batas kembali
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="setDueToday()">Hari ini 16.00</button>
                        <button type="button" class="btn btn-secondary btn-sm" x-on:click="setDueTomorrow()">Besok 16.00</button>
                    </div>
                    <input
                        id="due-at"
                        type="datetime-local"
                        x-model="dueAt"
                        required
                        class="input mt-2">
                    <input
                        type="text"
                        x-model="note"
                        class="input mt-2"
                        placeholder="Keperluan, mis. pasang ODP Blok C">
                </div>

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
                <button type="button" class="rounded-lg bg-white px-3 py-2 text-sm font-semibold text-ink-800 shadow-sm"
                    x-on:click="showHistory = false; loanFilter = 'all'">
                    Semua · <span x-text="loans.length"></span>
                </button>
                <button type="button" class="rounded-lg px-3 py-2 text-sm font-semibold text-bad-700 hover:bg-white"
                    x-on:click="showHistory = false; loanFilter = 'late'">
                    Terlambat · <span x-text="lateCount"></span>
                </button>
                <button type="button" class="rounded-lg px-3 py-2 text-sm font-semibold text-ink-600 hover:bg-white"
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
                                    x-on:click="beginReturn(loan)">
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

    <template x-teleport="body">
        <div
            x-show="returningLoan"
            x-cloak
            x-transition.opacity
            x-on:click.self="closeReturn()"
            x-on:keydown.escape.window="closeReturn()"
            class="fixed inset-0 z-[80] grid place-items-center overflow-y-auto bg-ink-950/70 p-4"
            role="presentation">
            <section
                class="panel w-full max-w-lg overflow-hidden"
                role="dialog"
                aria-modal="true"
                aria-labelledby="return-dialog-title">
                <header class="flex items-start justify-between border-b border-concrete-100 px-4 py-3">
                    <div>
                        <h2 id="return-dialog-title" class="font-semibold text-ink-900">Proses pengembalian</h2>
                        <p class="mt-0.5 text-sm text-ink-600">
                            Peminjam: <span class="font-semibold" x-text="returningLoan?.borrower"></span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="btn btn-ghost btn-icon"
                        aria-label="Tutup pengembalian"
                        x-bind:disabled="processingReturn"
                        x-on:click="closeReturn()">
                        <x-icon name="x" :size="18" />
                    </button>
                </header>

                <div class="space-y-4 p-4">
                    <div>
                        <label for="return-member-barcode" class="mb-1.5 block text-sm font-semibold text-ink-800">
                            Scan barcode anggota peminjam
                        </label>
                        <div class="flex gap-2">
                            <input
                                id="return-member-barcode"
                                type="text"
                                x-model="returnMemberBarcode"
                                x-on:keydown.enter.prevent="lookupReturnMember()"
                                x-on:input="returnMemberName = ''; returnMemberError = ''"
                                class="input min-w-0 flex-1"
                                placeholder="Scan barcode anggota untuk verifikasi"
                                autocomplete="off"
                                x-bind:disabled="processingReturn">
                            <button
                                type="button"
                                class="btn btn-secondary"
                                x-bind:disabled="processingReturn"
                                x-on:click="$dispatch('open-member-camera')">
                                Kamera
                            </button>
                            <button
                                type="button"
                                class="btn btn-secondary"
                                x-bind:disabled="processingReturn || !returnMemberBarcode.trim()"
                                x-on:click="lookupReturnMember()">
                                Cocokkan
                            </button>
                        </div>
                        <p
                            x-show="returnMemberName"
                            x-text="`Anggota cocok: ${returnMemberName}`"
                            class="mt-1.5 text-sm text-in-700"
                            role="status"></p>
                        <p
                            x-show="returnMemberError"
                            x-text="returnMemberError"
                            class="mt-1.5 text-sm text-bad-700"
                            role="alert"></p>
                    </div>

                    <fieldset>
                        <legend class="mb-2 text-sm font-semibold text-ink-800">
                            Pilih barang yang dikembalikan sekarang
                        </legend>
                        <p class="mb-2 text-xs text-ink-500">
                            Barang yang tidak dicentang tetap tercatat sebagai pinjaman aktif.
                        </p>
                        <div class="max-h-52 space-y-2 overflow-y-auto rounded-lg border border-concrete-200 p-2">
                            <template x-for="item in returningLoan?.borrowedItems ?? []" :key="item.serial">
                                <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 hover:bg-concrete-50">
                                    <input
                                        type="checkbox"
                                        x-model="returnSerials"
                                        x-bind:value="item.serial"
                                        class="size-4 rounded border-concrete-300 text-brand-900 focus:ring-brand-700"
                                        x-bind:disabled="processingReturn">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-medium text-ink-900" x-text="item.name"></span>
                                        <span class="font-mono text-xs text-ink-500" x-text="item.serial"></span>
                                    </span>
                                </label>
                            </template>
                        </div>
                    </fieldset>
                </div>

                <footer class="flex justify-end gap-2 border-t border-concrete-100 px-4 py-3">
                    <button
                        type="button"
                        class="btn btn-secondary"
                        x-bind:disabled="processingReturn"
                        x-on:click="closeReturn()">
                        Batal
                    </button>
                    <button
                        type="button"
                        class="btn btn-primary"
                        x-bind:disabled="processingReturn || !returnMemberName || !returnSerials.length"
                        x-on:click="submitReturn()">
                        <span x-text="processingReturn ? 'Menyimpan...' : 'Simpan pengembalian'"></span>
                    </button>
                </footer>
            </section>
        </div>
    </template>
</div>

<template x-teleport="body">
    <div
        x-data="toolCamera()"
        x-on:open-tool-camera.window="open('tool')"
        x-on:open-member-camera.window="open('member')"
        x-show="visible"
        x-cloak
        class="fixed inset-0 z-[80] flex items-center justify-center overflow-hidden bg-ink-950/70 p-3 sm:p-4"
        role="dialog"
        aria-modal="true"
        aria-label="Scan barcode">
        <section class="flex max-h-[calc(100dvh-1.5rem)] w-full max-w-[420px] min-w-0 flex-col overflow-hidden rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-concrete-100 px-4 py-3">
                <h3
                    class="text-sm font-semibold text-ink-900"
                    x-text="mode === 'member' ? 'Scan Barcode Anggota' : 'Scan Kode Alat'"></h3>
                <button type="button"
                    class="rounded-lg p-1 text-ink-500 hover:bg-concrete-100 hover:text-ink-800"
                    aria-label="Tutup"
                    x-on:click="close()">&times;</button>
            </div>

            <div class="relative w-full min-h-0 shrink overflow-hidden bg-ink-950 aspect-[4/3] max-h-[55dvh]">
                <video x-ref="video"
                    class="absolute inset-0 block h-full w-full object-cover"
                    style="transform: none; -webkit-transform: none"
                    autoplay muted playsinline></video>

                <div class="pointer-events-none absolute inset-0 grid place-items-center p-6">
                    <p class="absolute top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-ink-950/60 px-3 py-1 text-xs text-white">
                        Arahkan
                        <span x-text="mode === 'member' ? 'barcode anggota' : 'barcode alat'"></span>
                        ke dalam bingkai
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
                    class="absolute inset-x-3 bottom-3 rounded-lg bg-bad-700/90 px-3 py-2 text-center text-xs text-white">
                </p>
            </div>

            <p class="px-4 py-3 text-xs leading-relaxed text-ink-600 sm:text-sm">
                Arahkan
                <span x-text="mode === 'member' ? 'barcode anggota' : 'barcode alat'"></span>
                ke dalam bingkai.
                <span x-show="mode === 'member'">Data anggota akan dicocokkan dengan database.</span>
                <span x-show="mode !== 'member'">Kode yang terbaca akan ditambahkan ke daftar alat.</span>
            </p>

            <div class="flex justify-end gap-2 border-t border-concrete-200 px-4 py-3">
                <button type="button" class="btn btn-secondary" x-on:click="close()">Batal scan</button>
            </div>
        </section>
    </div>
</template>
@endsection
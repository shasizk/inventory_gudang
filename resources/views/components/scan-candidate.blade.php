@props(['mode' => 'out'])

@php
    $isIn = $mode === 'in';
@endphp

<div
    x-show="candidate !== null"
    x-cloak
    {{ $attributes->class('rounded-xl border border-concrete-200 bg-white p-3 text-ink-900 shadow-lg') }}
>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-medium text-ink-500">
                Kode terbaca · {{ $isIn ? 'Barang masuk' : 'Barang keluar' }}
            </p>
            <p class="mt-1 truncate font-mono font-semibold" x-text="candidate?.code"></p>
            <p
                x-show="candidate?.name"
                class="mt-1 truncate text-sm text-ink-700"
                x-text="candidate?.name"
            ></p>
        </div>

        <button
            type="button"
            class="btn btn-ghost btn-icon shrink-0"
            x-on:click="dismissCandidate()"
            aria-label="Batalkan scan"
        >
            <x-icon name="x" :size="18" />
        </button>
    </div>

    <p
        x-show="candidate?.found === false"
        class="mt-2 text-sm text-warn-700"
    >
        Kode belum terdaftar. Pastikan kode alat benar sebelum melanjutkan.
    </p>

    @unless ($isIn)
        <p
            x-show="candidate?.stock !== null && candidate?.stock !== undefined"
            class="mt-2 text-sm text-ink-600"
        >
            Stok: <span x-text="candidate?.stock"></span>
            <span x-text="candidate?.unit"></span>
        </p>
    @endunless

    <div class="mt-3 flex justify-end gap-2">
        <button
            type="button"
            class="btn btn-secondary btn-sm"
            x-on:click="dismissCandidate()"
        >
            Batal
        </button>
        <button
            type="button"
            class="btn btn-primary btn-sm"
            x-on:click="confirmCandidate()"
        >
            Konfirmasi scan
        </button>
    </div>
</div>
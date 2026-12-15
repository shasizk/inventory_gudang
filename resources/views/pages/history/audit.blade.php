{{-- $audits : {id, at, user, role, module, action ('create'|'update'|'delete'|'login'|'scan'|'door'|'export'), description, ip} --}}
@extends('layouts.app')
@section('title', 'Audit log')
@section('section', 'History')

@section('content')
    @php
        // Pengaman: bila controller lupa mengirim variabel, halaman tetap tampil dengan data kosong (bukan error 500)
        $__missing = array_values(array_diff(['audits'], array_keys(get_defined_vars())));
        $audits ??= collect();
    @endphp
    <x-dev-missing :vars="$__missing" />
    @php
        $actions = [
            'door' => ['Pintu', 'gudang'],
            'forced_open' => ['Pintu dibuka paksa', 'danger'],
        ];
        $modules = ['Smart Lock'];
    @endphp

    <x-page-header
    title="Audit log"
    description="Jejak semua perubahan data dan kejadian keamanan. Tidak bisa diubah atau dihapus dari aplikasi.">
    <x-slot:actions>
        <x-button
            href="{{ route('history.audit.export', request()->query()) }}"
            variant="secondary"
            icon="download">
            Ekspor CSV
        </x-button>
    </x-slot:actions>
</x-page-header>

    <x-role-gate :allow="['owner', 'admin']" title="Audit log khusus Owner dan Admin"
                 text="Log aktivitas Smart Lock berasal dari perangkat pintu. Alamat IP tidak tersedia untuk catatan perangkat.">

    <x-table :rows="$audits" caption="Audit log sistem" scroll empty-icon="shield"
              empty-title="Audit log masih kosong" empty-text="Aktivitas pintu gudang dan alarm akan tampil setelah perangkat mengirim log.">
        <x-slot:toolbar>
    <form method="GET" action="{{ route('history.audit') }}"
          class="flex flex-wrap items-center gap-2">
        <label class="relative min-w-[220px] flex-1 sm:max-w-sm">
            <span class="sr-only">Cari aksi, nama, atau IP</span>
            <x-icon name="search" :size="18"
                    class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-400" />
            <input type="search" name="q" value="{{ request('q') }}"
                   placeholder="Cari aksi, nama, atau IP"
                   class="input pl-9">
        </label>

        <select name="module" class="input w-auto" aria-label="Modul"
                x-on:change="$el.form.requestSubmit()">
            <option value="">Semua modul</option>
            <option value="Smart Lock" @selected(request('module') === 'Smart Lock')>
                Smart Lock
            </option>
        </select>

        <select class="input w-auto" aria-label="Pengguna">
            <option>Semua pengguna</option>
        </select>

        <select name="date" class="input w-auto" aria-label="Tanggal"
                x-on:change="$el.form.requestSubmit()">
            <<option value="{{ today()->toDateString() }}"
    @selected(
        !request()->query->has('date')
        || request('date') === today()->toDateString()
    )>
    Hari ini
</option>

<option value=""
    @selected(
        request()->query->has('date')
        && blank(request('date'))
    )>
    Semua tanggal
</option>
        </select>

        <label class="ml-auto flex items-center gap-2 text-sm">
            <input type="checkbox" name="action" value="forced_open" class="check"
       @checked(request('action') === 'forced_open')
       x-on:change="$el.form.requestSubmit()">
            <span class="text-ink-500">Hanya pintu dibuka paksa</span>
        </label>
    </form>
</x-slot:toolbar>
      <x-slot:head>
    <tr>
        <th>Waktu</th>
        <th>Pengguna</th>
        <th>Modul</th>
        <th>Aksi &amp; keterangan</th>
        <th>Alamat IP</th>
    </tr>
</x-slot:head>

@foreach ($audits as $a)
    @php
        [$label] = $actions[$a->action] ?? [ucfirst($a->action), 'neutral'];
        $isSecurity = $a->action === 'forced_open';
        $dotColor = $isSecurity
            ? 'bg-red-600'
            : ($a->action === 'door' ? 'bg-amber-500' : 'bg-concrete-300');
    @endphp

    <tr @class([
        'bg-red-50 hover:bg-red-100/70' => $isSecurity,
        'hover:bg-concrete-50' => ! $isSecurity,
    ])>
        <td class="whitespace-nowrap">
            <div class="flex items-center gap-2">
                <span class="size-1.5 shrink-0 rounded-full {{ $dotColor }}"></span>
                @php
                $at = \Illuminate\Support\Carbon::parse($a->at);
                $timeLabel = $at->isToday()
                    ? $at->format('H.i')
                    : $at->format('d/m/Y H.i');
            @endphp

            <time datetime="{{ $at->toIso8601String() }}"
                title="{{ $at->translatedFormat('d F Y, H.i') }}"
                class="num whitespace-nowrap">
                {{ $timeLabel }}
            </time>
            </div>
        </td>

        <td><x-cell.person :name="$a->user" :role="$a->role" /></td>

        <td class="whitespace-nowrap">
            <span class="badge badge-neutral">{{ $a->module }}</span>
        </td>

        <td class="min-w-[280px]">
            <div @class([
                'font-semibold' => true,
                'text-red-700' => $isSecurity,
                'text-ink-900' => ! $isSecurity,
            ])>
                {{ $label }}
            </div>

            @if (filled($a->description) &&
                mb_strtolower(rtrim(trim($a->description), '!. ')) !== mb_strtolower($label))
                <div class="mt-0.5 text-xs text-ink-500">{{ $a->description }}</div>
            @endif
        </td>

        <td><x-cell.code :value="$a->ip ?? '-'" class="text-ink-500" /></td>
    </tr>
@endforeach
<x-slot:footer>
    <div class="flex flex-1 flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-4 text-xs text-ink-500">
            <span class="flex items-center gap-1.5">
                <span class="size-1.5 rounded-full bg-red-600"></span> Keamanan
            </span>
            <span class="flex items-center gap-1.5">
                <span class="size-1.5 rounded-full bg-amber-500"></span> Perlu dicek
            </span>
            <span class="flex items-center gap-1.5">
                <span class="size-1.5 rounded-full bg-concrete-300"></span> Biasa
            </span>
        </div>
        <span class="text-xs text-ink-500">Log audit tidak dapat diubah atau dihapus.</span>
    </div>
</x-slot:footer>
    </x-table>
    </x-role-gate>
@endsection

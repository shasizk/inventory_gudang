<tr data-door-log-id="{{ $log->id }}" @class(['bg-bad-50/50' => $log->result === 'denied'])>
    <td data-label="Waktu"><x-cell.datetime :value="$log->at" seconds /></td>
    <td data-label="Nama"><x-cell.person :name="$log->name" :role="$log->role" /></td>
    <td data-label="Pintu"><x-status-badge :status="$log->door" /></td>

    <td data-label="Arah">
        @if (($log->method ?? null) === 'alarm')
            <span class="badge badge-bad">
                <x-icon name="alert" :size="14" />
                <span>PAKSA</span>
            </span>
        @else
            <x-status-badge :status="$log->direction" />
        @endif
    </td>

    <td data-label="Cara akses" class="text-sm">
        @if (($log->method ?? null) === 'two_step')
            Verifikasi 2 langkah
            <span class="block text-ink-500">
                {{ $log->companion ? 'Didampingi ' . $log->companion : 'Tanpa pendamping' }}
            </span>
        @else
            Kartu RFID langsung
        @endif
    </td>

    <td data-label="Hasil">
        @if (($log->method ?? null) === 'alarm')
            <span class="text-[13px] font-semibold text-bad-700">Peringatan</span>
            <p class="mt-1 text-[13px] text-bad-700">Pintu terbuka tanpa tap kartu</p>
        @else
            <x-status-badge :status="$log->result" />
            @if ($log->result === 'denied' && $log->reason)
                <x-cell.text :value="$log->reason" max="30ch" lines="2" class="mt-1 text-[13px] text-bad-700" />
            @endif
        @endif
    </td>
</tr>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Inventaris Gudang</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 9px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 18px 0 7px; }
        p { color: #596579; margin: 0 0 12px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #eaf0f6; }
        .empty { color: #64748b; font-style: italic; }
    </style>
</head>
<body>
    <h1>Laporan Inventaris Gudang</h1>
    <p>Periode {{ $period }} · Dibuat {{ now()->format('d-m-Y H:i') }}</p>

    @foreach ($sections as $section)
        <h2>{{ [
            'mutasi' => 'Riwayat Aktivitas Barang',
            'stok' => 'Stok per Kategori',
            'peminjaman' => 'Peminjaman',
            'absensi' => 'Absensi',
            'akses' => 'Riwayat Akses Pintu',
        ][$section] }}</h2>
        <table>
            @if ($section === 'mutasi')
                <thead><tr><th>Tanggal</th><th>Aktivitas</th><th>Barang</th><th>Serial</th><th>Kategori</th><th>Jumlah</th><th>Pelaku / Petugas</th></tr></thead>
                <tbody>
                    @forelse ($report[$section] as $row)
                        <tr><td>{{ $row['date'] }}</td><td>{{ $row['type'] }}</td><td>{{ $row['item'] }}</td><td>{{ $row['serial'] }}</td><td>{{ $row['category'] }}</td><td>{{ $row['qty'] }}</td><td>{{ $row['actor'] }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="empty">Tidak ada data pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            @elseif ($section === 'stok')
                <thead><tr><th>Kategori</th><th>Masuk</th><th>Keluar</th><th>Selisih</th><th>Dipinjam Aktif</th><th>Stok Tersedia</th><th>Paling Sering Keluar</th></tr></thead>
                <tbody>
                    @forelse ($report[$section] as $row)
                        <tr><td>{{ $row['name'] }}</td><td>{{ $row['incoming'] }}</td><td>{{ $row['outgoing'] }}</td><td>{{ $row['difference'] }}</td><td>{{ $row['borrowed'] }}</td><td>{{ $row['stock'] }}</td><td>{{ $row['popular'] }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="empty">Tidak ada kategori.</td></tr>
                    @endforelse
                </tbody>
            @elseif ($section === 'peminjaman')
                <thead><tr><th>Tanggal</th><th>Nomor Anggota</th><th>Peminjam</th><th>Peran</th><th>Barang</th><th>Jumlah</th><th>Jatuh Tempo</th><th>Status Kembali</th></tr></thead>
                <tbody>
                    @forelse ($report[$section] as $row)
                        <tr><td>{{ $row['date'] }}</td><td>{{ $row['member_number'] }}</td><td>{{ $row['borrower'] }}</td><td>{{ $row['role'] }}</td><td>{{ $row['items'] }}</td><td>{{ $row['qty'] }}</td><td>{{ $row['due_at'] }}</td><td>{{ $row['returned_at'] }}</td></tr>
                    @empty
                        <tr><td colspan="8" class="empty">Tidak ada peminjaman pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            @elseif ($section === 'absensi')
                <thead><tr><th>Tanggal</th><th>Nama</th><th>Peran</th><th>Masuk</th><th>Pulang</th></tr></thead>
                <tbody>
                    @forelse ($report[$section] as $row)
                        <tr><td>{{ $row['date'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['role'] }}</td><td>{{ $row['check_in'] }}</td><td>{{ $row['check_out'] }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="empty">Tidak ada absensi pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            @else
                <thead><tr><th>Waktu</th><th>Nama</th><th>Peran</th><th>Pintu</th><th>Arah</th><th>Hasil</th><th>Metode</th><th>Keterangan</th></tr></thead>
                <tbody>
                    @forelse ($report[$section] as $row)
                        <tr><td>{{ $row['date'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['role'] }}</td><td>{{ $row['door'] }}</td><td>{{ $row['direction'] }}</td><td>{{ $row['result'] }}</td><td>{{ $row['method'] }}</td><td>{{ $row['reason'] }}</td></tr>
                    @empty
                        <tr><td colspan="8" class="empty">Tidak ada log pintu pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            @endif
        </table>
    @endforeach
</body>
</html>
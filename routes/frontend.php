<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\DoorApiController;
use App\Http\Controllers\AttendanceController;
use App\Models\Attendance;
use App\Models\DoorLog;
use App\Models\RfidCard;
use App\Models\User;
use Illuminate\Support\Carbon;

$demoRoles = ['owner', 'admin', 'teknisi', 'noc'];

/*
| Variabel peran untuk semua view: $currentRole, $isOwner, $canManage.
| Mode demo: ?as=teknisi untuk mencoba tampilan per peran tanpa login.
| (Boleh dipindah ke AppServiceProvider::boot oleh tim backend.)
*/
$isDemo = fn() => (bool) config('app.ui_demo', app()->isLocal());

View::composer('*', function ($view) use ($demoRoles, $isDemo) {
    // Di luar mode demo, pengunjung yang belum login dianggap "guest" (tanpa hak apa pun), BUKAN Owner.
    $role = strtolower((string) (auth()->user()->role ?? ($isDemo() ? 'owner' : 'guest')));
    if (! in_array($role, $demoRoles, true)) {
        $role = 'guest';
    }

    if ($isDemo()) {
        if (in_array(request('as'), $demoRoles, true)) {
            session(['ui_as' => request('as')]);
        }
        $role = session('ui_as', $role);
    }

    $view->with([
        'currentRole' => $role,
        'isOwner' => $role === 'owner',
        'canManage' => in_array($role, ['owner', 'admin'], true),
    ]);
});

/* ---------- Dummy data ---------- */
$rows = fn(array $items) => collect($items)->map(fn($item) => (object) $item);

$categories = $rows([
    ['id' => 1, 'code' => 'RTR', 'name' => 'Perangkat jaringan', 'description' => 'Router, switch, access point, modul SFP', 'items_count' => 4],
    ['id' => 2, 'code' => 'KBL', 'name' => 'Kabel & konektor', 'description' => 'Kabel UTP, fiber optik, patch cord, konektor RJ45', 'items_count' => 3],
    ['id' => 3, 'code' => 'ONT', 'name' => 'Perangkat FTTH', 'description' => 'ONT, ODP, splitter', 'items_count' => 2],
    ['id' => 4, 'code' => 'TLS', 'name' => 'Peralatan kerja', 'description' => 'Tang crimping, LAN tester, OPM', 'items_count' => 0],
]);

$stocks = $rows([
    ['id' => 1, 'name' => 'Router MikroTik hEX RB750Gr3', 'category' => 'Perangkat jaringan', 'total_in' => 30, 'total_out' => 18, 'stock' => 12, 'min_stock' => 5, 'unit' => 'unit', 'last_out_at' => now()->subMinutes(4)],
    ['id' => 2, 'name' => 'Kabel UTP Cat6 roll 305 m', 'category' => 'Kabel & konektor', 'total_in' => 10, 'total_out' => 6, 'stock' => 4, 'min_stock' => 3, 'unit' => 'roll', 'last_out_at' => now()->subHours(3)],
    ['id' => 3, 'name' => 'ONT ZTE F670L', 'category' => 'Perangkat FTTH', 'total_in' => 24, 'total_out' => 24, 'stock' => 0, 'min_stock' => 4, 'unit' => 'unit', 'last_out_at' => now()->subHours(2)],
    ['id' => 4, 'name' => 'Modul SFP 1.25G 20 km', 'category' => 'Perangkat jaringan', 'total_in' => 40, 'total_out' => 13, 'stock' => 27, 'min_stock' => 6, 'unit' => 'unit', 'last_out_at' => now()->subDays(2)],
    ['id' => 5, 'name' => 'Konektor RJ45 Cat6 (isi 100)', 'category' => 'Kabel & konektor', 'total_in' => 15, 'total_out' => 13, 'stock' => 2, 'min_stock' => 5, 'unit' => 'pak', 'last_out_at' => now()->subHours(4)],
    ['id' => 6, 'name' => 'Switch TP-Link TL-SG108', 'category' => 'Perangkat jaringan', 'total_in' => 12, 'total_out' => 3, 'stock' => 9, 'min_stock' => 3, 'unit' => 'unit', 'last_out_at' => now()->subWeek()],
]);

$movements = $rows([
    ['id' => 9, 'at' => now()->subMinutes(4), 'item_name' => 'Router MikroTik hEX RB750Gr3', 'serial' => 'SN-RTR-261021-A7K2', 'type' => 'out', 'qty' => 1, 'stock_after' => 12, 'user' => 'Rizky Pratama', 'role' => 'teknisi'],
    ['id' => 8, 'at' => now()->subMinutes(25), 'item_name' => 'Modul SFP 1.25G 20 km', 'serial' => 'SN-SFP-260930-L3P8', 'type' => 'in', 'qty' => 10, 'stock_after' => 27, 'user' => 'Dewi Lestari', 'role' => 'owner'],
    ['id' => 7, 'at' => now()->subHours(2), 'item_name' => 'ONT ZTE F670L', 'serial' => 'SN-ONT-261002-Q9M1', 'type' => 'out', 'qty' => 1, 'stock_after' => 0, 'user' => 'Fajar Nugroho', 'role' => 'noc'],
    ['id' => 6, 'at' => now()->subHours(3), 'item_name' => 'Kabel UTP Cat6 roll 305 m', 'serial' => '8991002105539', 'type' => 'out', 'qty' => 1, 'stock_after' => 4, 'user' => 'Andi Saputra', 'role' => 'admin'],
    ['id' => 5, 'at' => now()->subDay(), 'item_name' => 'Switch TP-Link TL-SG108', 'serial' => '6935364072339', 'type' => 'in', 'qty' => 5, 'stock_after' => 9, 'user' => 'Dewi Lestari', 'role' => 'owner'],
]);


$loanRows = $rows([
    ['id' => 1, 'borrower' => 'Bima Aditya', 'role' => 'Teknisi', 'items' => 'Tang crimping RJ45, Kabel tester remote', 'toolCodes' => ['ALT-001'], 'borrowedAt' => '4 Des, 08.10', 'due' => '7 Des, 16.00', 'state' => 'late', 'label' => 'Terlambat 1 hari', 'note' => 'Pengembalian ditolak: Kabel tester remote belum ada.'],
    ['id' => 2, 'borrower' => 'Fajar Nugroho', 'role' => 'NOC', 'items' => 'LAN tester', 'toolCodes' => ['ALT-002'], 'borrowedAt' => '8 Des, 06.30', 'due' => '8 Des, 07.00', 'state' => 'late', 'label' => 'Terlambat 3 jam', 'note' => ''],
    ['id' => 3, 'borrower' => 'Sinta Maharani', 'role' => 'NOC', 'items' => 'Fusion splicer', 'toolCodes' => ['ALT-006'], 'borrowedAt' => '7 Des, 13.05', 'due' => '9 Des, 16.00', 'state' => 'borrowed', 'label' => 'Dipinjam', 'note' => ''],
    ['id' => 4, 'borrower' => 'Rizky Pratama', 'role' => 'Teknisi', 'items' => 'Tangga lipat 2 m', 'toolCodes' => ['ALT-009'], 'borrowedAt' => '8 Des, 08.20', 'due' => '8 Des, 16.00', 'state' => 'due', 'label' => 'Jatuh tempo hari ini', 'note' => ''],
]);

$doorLogs = $rows([
    ['id' => 6, 'at' => now()->subMinutes(1), 'name' => 'Dewi Lestari', 'role' => 'owner', 'door' => 'gudang', 'direction' => 'in', 'method' => 'rfid', 'companion' => null, 'result' => 'granted', 'reason' => null],
    ['id' => 5, 'at' => now()->subMinutes(10), 'name' => 'Kartu tidak dikenal', 'role' => null, 'door' => 'ict', 'direction' => 'in', 'method' => 'rfid', 'companion' => null, 'result' => 'denied', 'reason' => 'UID 4F A1 09 C2 belum terdaftar'],
    ['id' => 4, 'at' => now()->subMinutes(45), 'name' => 'Fajar Nugroho', 'role' => 'noc', 'door' => 'ict', 'direction' => 'in', 'method' => 'two_step', 'companion' => 'Andi Saputra (Admin)', 'result' => 'granted', 'reason' => null],
    ['id' => 3, 'at' => now()->subHours(2), 'name' => 'Rizky Pratama', 'role' => 'teknisi', 'door' => 'gudang', 'direction' => 'in', 'method' => 'two_step', 'companion' => null, 'result' => 'denied', 'reason' => 'Waktu tunggu tap Admin/Owner habis (30 detik)'],
    ['id' => 2, 'at' => now()->subHours(3), 'name' => 'Andi Saputra', 'role' => 'admin', 'door' => 'gudang', 'direction' => 'out', 'method' => 'rfid', 'companion' => null, 'result' => 'granted', 'reason' => null],
]);


$incomingByDay = [8, 3, 6, 8, 0, 0, 8, 6, 9, 7, 4, 0, 3, 16];
$outgoingByDay = [6, 3, 6, 8, 0, 0, 8, 6, 9, 7, 4, 0, 3, 4];

$reportDashboard = [
    'period' => '24 November s.d. 7 Desember 2026',
    'summary' => [
        'incoming' => 78,
        'outgoing' => 64,
        'difference' => 14,
        'loans' => 27,
        'pending_loans' => 2,
    ],
    'chart' => collect(range(0, 13))->map(fn ($index) => [
        'day' => \Illuminate\Support\Carbon::create(2026, 11, 24)->addDays($index)->format('d'),
        'incoming' => $incomingByDay[$index],
        'outgoing' => $outgoingByDay[$index],
    ])->all(),
    'categories' => [
        ['name' => 'Kabel & konektor', 'incoming' => 30, 'outgoing' => 25, 'difference' => 5, 'popular' => 'Konektor RJ45 Cat6'],
        ['name' => 'Perangkat jaringan', 'incoming' => 26, 'outgoing' => 16, 'difference' => 10, 'popular' => 'Router MikroTik hEX'],
        ['name' => 'Perangkat FTTH', 'incoming' => 14, 'outgoing' => 18, 'difference' => -4, 'popular' => 'ONT ZTE F670L'],
        ['name' => 'Peralatan kerja', 'incoming' => 8, 'outgoing' => 5, 'difference' => 3, 'popular' => 'Isolasi listrik'],
    ],
];

/* ---------- Masuk & keluar akun (stub pratinjau) ----------
| Backend: ganti dengan controller autentikasi (mis. Breeze/Fortify) yang menerima field
| `login` (username ATAU email), `password`, `remember`, lalu lindungi rute lain dengan ->middleware('auth').
*/
// Route::view('/login', 'pages.auth.login')->name('login');

// Route::post('/login', function () use ($demoRoles, $isDemo) {
//     // DIPAKE BACKEND
//     // Pengaman produksi: stub ini menerima kata sandi apa pun, jadi hanya boleh aktif di mode demo
//     // if (! $isDemo()) {
//     //     return back()->withErrors(['login' => 'Login belum tersambung ke backend. Hubungi tim backend.'])->onlyInput('login');
//     // }
//     // $data = request()->validate(
//     //     ['login' => 'required|string', 'password' => 'required|string'],
//     //     ['login.required' => 'Isi username atau email.', 'password.required' => 'Isi kata sandi.'],
//     // );
//     // // Pemicu untuk menguji tampilan error di mode pratinjau
//     // if ($data['password'] === 'salah') {
//     //     return back()->withErrors(['login' => 'Username atau kata sandi salah.'])->onlyInput('login');
//     // }
//     // if ($data['password'] === 'kunci') {
//     //     return back()->withErrors(['login' => 'Akun dikunci sementara.'])->onlyInput('login')->with('throttle_seconds', 30);
//     // }
//     // $role = in_array(request('demo_role'), $demoRoles, true) ? request('demo_role') : 'owner';
//     // session(['ui_as' => $role]);
//     // request()->session()->regenerate();

//     // return redirect()->intended(route('dashboard'))->with('success', 'Berhasil masuk sebagai ' . ($role === 'noc' ? 'NOC' : ucfirst($role)) . ' (mode pratinjau).');
// });

// Route::post('/logout', function () {
//     //DIPAKE BACKEND
//     // session()->forget('ui_as');
//     // request()->session()->invalidate();
//     // request()->session()->regenerateToken();

//     // return redirect()->route('login')->with('success', 'Anda sudah keluar dari akun.');
// })->name('logout');

/* ---------- Halaman ---------- */
// Route::redirect('/', '/dashboard'); DIPAKE BACKEND

Route::get('/dashboard', fn() => view('pages.dashboard', [
    'stats' => [
        'stock_total' => $stocks->sum('stock'),
        'sku' => $stocks->count(),
        'in_today' => 10,
        'out_today' => 3,
        'low_stock' => $stocks->filter(fn($s) => $s->stock <= $s->min_stock)->count(), // habis + di bawah minimum
        'people_inside' => 2,
    ],
    'lowStock' => $stocks->filter(fn($s) => $s->stock <= $s->min_stock)->sortBy('stock')->values(),
    // Desain A: ringkasan kondisi stok & barang paling sering keluar (backend: ganti dengan query asli)
    'stockSummary' => [
        'aman' => $stocks->filter(fn($s) => $s->stock > $s->min_stock)->count(),
        'menipis' => $stocks->filter(fn($s) => $s->stock > 0 && $s->stock <= $s->min_stock)->count(),
        'habis' => $stocks->filter(fn($s) => $s->stock <= 0)->count(),
    ],
    'topOut' => $stocks->sortByDesc('total_out')->take(5)->map(fn($s) => (object) ['name' => $s->name, 'qty' => $s->total_out, 'unit' => $s->unit])->values(),
]))->name('dashboard');

Route::prefix('barang-masuk')->group(function () use ($rows, $categories) {
    //dipake backend
    // Route::get('/kategori', fn () => view('pages.barang-masuk.kategori', ['categories' => $categories]))->name('kategori.index');

    // Route::get('/serial-number', fn () => view('pages.barang-masuk.serial-number', [
    // //dipake backend
    // ]))->name('serial.index');

    Route::get('/', fn() => view('pages.barang-masuk.index', [
        'categories' => $categories,
        //dipake backend
    ]))->name('barang-masuk.index');
});

Route::get('/absensi', [AttendanceController::class, 'index'])->name('absensi.index');
Route::get('/absensi/rekap-bulanan', [AttendanceController::class, 'monthlyReport'])->name('absensi.rekap-bulanan');
Route::post('/absensi/check-in', [AttendanceController::class, 'checkIn'])->name('absensi.check-in');
Route::post('/absensi/check-out', [AttendanceController::class, 'checkOut'])->name('absensi.check-out');
Route::get('/absensi/{attendance}/foto/{type}', [AttendanceController::class, 'photo'])
    ->whereIn('type', ['check-in', 'check-out'])
    ->name('absensi.photo');

Route::prefix('barang-keluar')->group(function () use ($stocks, $movements) {
    Route::get('/stok', function () use ($stocks) {
        $state = fn($s) => $s->stock === 0 ? 'habis' : ($s->stock <= $s->min_stock ? 'menipis' : 'aman');
        $counts = $stocks->countBy($state);

        return view('pages.barang-keluar.stok', [
            'stocks' => request('status') ? $stocks->filter(fn($s) => $state($s) === request('status'))->values() : $stocks,
            'summary' => ['all' => $stocks->count(), 'aman' => $counts['aman'] ?? 0, 'menipis' => $counts['menipis'] ?? 0, 'habis' => $counts['habis'] ?? 0],
        ]);
    })->name('stok.index');

    Route::get('/', fn() => view('pages.barang-keluar.index', [
        'outgoing' => $movements->where('type', 'out')->map(fn($m) => (object) [
            ...(array) $m,
            'category' => 'Perangkat jaringan',
            'source' => $m->id % 2 ? 'scanner' : 'manual',
        ])->values(),
    ]))->name('barang-keluar.index');
});


Route::get('/peminjaman', fn () => view('pages.peminjaman.index', [
    'loans' => $loanRows,
]))->name('peminjaman.index');



// Route::get('/absensi', function () {
//     $filters = request()->validate([
//         'date' => ['nullable', 'date_format:Y-m-d'],
//         'role' => ['nullable', 'in:teknisi,noc'],
//         'q' => ['nullable', 'string', 'max:100'],
//     ]);
//     $date = Carbon::parse($filters['date'] ?? today()->toDateString());

//     $cards = RfidCard::query()
//         ->whereRaw('LOWER(role) IN (?, ?)', ['teknisi', 'noc'])
//         ->orderBy('name')
//         ->get();

//     $attendanceByUid = $cards->mapWithKeys(function (RfidCard $card) use ($date) {
//         $uid = strtoupper(preg_replace('/[^0-9A-F]/', '', $card->uid));

//         return [$uid => (object) [
//             'name' => $card->name,
//             'role' => strtolower($card->role),
//             'date' => $date,
//             'first_tap' => null,
//             'last_tap' => null,
//             'door' => '-',
//         ]];
//     });

//     $logs = DoorLog::query()
//         ->whereDate('at', $date->toDateString())
//         ->where('result', 'granted')
//         ->where(function ($query) {
//             $query->where(function ($query) {
//                 $query->whereNotNull('uid')
//                     ->whereRaw('LOWER(role) IN (?, ?)', ['teknisi', 'noc']);
//             })->orWhere(function ($query) {
//                 $query->where('method', 'exit_button')
//                     ->where('direction', 'out')
//                     ->where('door', 'gudang');
//             });
//         })
//         ->orderBy('at')
//         ->get();

//     $inside = [];

//     foreach ($logs as $log) {
//         if ($log->method === 'exit_button') {
//             if ($inside) {
//                 asort($inside, SORT_NUMERIC);
//                 $uid = array_key_last($inside);
//                 $attendanceByUid[$uid]->last_tap = $log->at;
//                 $attendanceByUid[$uid]->door = $log->door;
//                 unset($inside[$uid]);
//             }

//             continue;
//         }

//         $uid = strtoupper(preg_replace('/[^0-9A-F]/', '', (string) $log->uid));

//         if (! isset($attendanceByUid[$uid])) {
//             continue;
//         }

//         $attendance = $attendanceByUid[$uid];

//         if ($log->direction === 'out') {
//             if ($attendance->first_tap && isset($inside[$uid])) {
//                 $attendance->last_tap = $log->at;
//                 $attendance->door = $log->door;
//                 unset($inside[$uid]);
//             }

//             continue;
//         }

//         if ($log->direction === 'in') {
//             $attendance->first_tap ??= $log->at;
//             $attendance->door = $log->door;
//             $inside[$uid] = $log->at->timestamp;
//         }
//     }

//     $attendance = $attendanceByUid
//         ->filter(fn ($row) => ! ($filters['role'] ?? null) || $row->role === $filters['role'])
//         ->filter(fn ($row, $uid) => ! ($filters['q'] ?? null)
//             || stripos($row->name, $filters['q']) !== false
//             || stripos($uid, $filters['q']) !== false)
//         ->values();

//     return view('pages.absensi.index', compact('attendance'));
// })->name('absensi.index');

Route::prefix('user-management')->group(function () {
    // dipake backend (RfidCardController)
    // Route::get('/kartu', fn () => view('pages.users.cards', ...))->name('cards.index');

    Route::get('/akun', function () {
        $users = User::query()
            ->when(request('search'), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('username')
            ->paginate(15)
            ->withQueryString();

        return view('pages.users.index', compact('users'));
    })->name('users.index');
});

Route::get('/laporan', fn() => view('pages.laporan.index', [
    'categories' => $categories,
    'report' => ['stok' => $stocks, 'mutasi' => $movements, 'absensi' => collect(), 'akses' => $doorLogs],
    'dashboard' => $reportDashboard,
    'absensi' => Attendance::with('user')->latest('attendance_date')->limit(20)->get()->map(fn($row) => (object) [
        'name' => $row->user->name,
        'role' => $row->user->role,
        'date' => $row->attendance_date,
        'first_tap' => $row->check_in_at,
        'last_tap' => $row->check_out_at,
    ]),
]))->name('laporan.index');
Route::get('/laporan/export', fn() => response()->json(['message' => 'Ekspor belum diimplementasikan backend.'], 501))->name('laporan.export');

Route::prefix('history')->name('history.')->group(function () use ($rows, $doorLogs, $movements) {
    // dipake backend (DoorLogController)
    // Route::get('/pintu', fn () => view('pages.history.door', ['logs' => $doorLogs]))->name('door');
    Route::get('/barang', fn() => view('pages.history.barang', ['movements' => $movements]))->name('barang');
    Route::get('/audit', function (Request $request) {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'module' => ['nullable', 'in:Smart Lock'],
            'action' => ['nullable', 'in:door,forced_open'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = DoorLog::query()->where('door', 'gudang')->latest('at');

        if (! empty($filters['q'])) {
            $search = $filters['q'];
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('uid', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
            });
        }

        if (($filters['action'] ?? null) === 'forced_open') {
            $query->where('method', 'alarm');
        } elseif (($filters['action'] ?? null) === 'door') {
            $query->where('method', '!=', 'alarm');
        }

        if (! empty($filters['date'])) {
            $query->whereDate('at', $filters['date']);
        }

        $logs = $query->paginate(25)->withQueryString();
        $audits = $logs->through(fn(DoorLog $log) => (object) [
            'id' => $log->id,
            'at' => $log->at,
            'user' => $log->name,
            'role' => $log->role,
            'module' => 'Smart Lock',
            'action' => $log->method === 'alarm' ? 'forced_open' : 'door',
            'description' => trim(implode(' — ', array_filter([
                $log->reason,
                $log->uid ? 'UID ' . $log->uid : null,
            ]))),
            'ip' => null,
        ]);

        return view('pages.history.audit', compact('audits'));
    })->name('audit');
});

/* ---------- Stub aksi form (POST/PUT/DELETE) ---------- */
$resources = [
    //dipake backend
    // 'kategori' => 'barang-masuk/kategori',
    // 'serial' => 'barang-masuk/serial-number',
    'barang-masuk' => 'barang-masuk',
    // 'cards' => 'user-management/kartu',
    'users' => 'user-management/akun',
];
$stub = fn(string $message) => fn() => $isDemo()
    ? back()->with('success', $message)
    : back()->with('error', 'Fitur ini belum tersambung ke backend, data tidak disimpan.');
foreach ($resources as $name => $path) {
    Route::post($path, $stub('Data tersimpan (mode pratinjau, belum masuk database).'))->name("$name.store");
    Route::put("$path/{id}", $stub('Perubahan tersimpan (mode pratinjau).'))->name("$name.update");
    Route::delete("$path/{id}", $stub('Data dihapus (mode pratinjau).'))->name("$name.destroy");
}
// Desain A: ubah batas minimum stok per barang (field: min_stock). Backend: ganti dengan controller asli.
Route::put('barang-keluar/stok/{id}', $stub('Batas minimum disimpan (mode pratinjau).'))->name('stok.update');

/*
| Endpoint JSON untuk komponen interaktif. Kontrak request/response: docs/kontrak-payload.md
| Prefix "ajax" (bukan "api") agar memakai sesi login & CSRF web, terpisah dari routes/api.php milik ESP32.
| Saat ui_demo aktif, front-end tidak memanggil endpoint ini (dijawab simulator JS).
*/
Route::prefix('ajax')->name('ajax.')->group(function () {
    $notYet = fn() => response()->json(['message' => 'Endpoint belum diimplementasikan backend.'], 501);
    Route::get('/door/status', [DoorApiController::class, 'status'])->name('door.status');
    // dipake backend (DoorApiController@pending)
    // Route::get('/rfid/pending', $notYet)->name('rfid.pending');
    Route::get('/activity/latest', $notYet)->name('activity.latest');
    Route::get('/stats/circulation', $notYet)->name('stats.circulation');
    Route::get('/barang/lookup', $notYet)->name('barang.lookup');
    Route::post('/barang/keluar/scan', $notYet)->name('barang.keluar.scan');
});



Route::get('/audit/export', function (Request $request) {
    abort_unless(
        in_array(strtolower((string) $request->user()->role), ['owner', 'admin'], true),
        403
    );

    $filters = $request->validate([
        'q' => ['nullable', 'string', 'max:100'],
        'module' => ['nullable', 'in:Smart Lock'],
        'action' => ['nullable', 'in:door,forced_open'],
        'date' => ['nullable', 'date_format:Y-m-d'],
    ]);

    $query = DoorLog::query()
        ->where('door', 'gudang')
        ->latest('at');

    if (! empty($filters['q'])) {
        $search = $filters['q'];
        $query->where(function ($query) use ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('uid', 'like', "%{$search}%")
                ->orWhere('reason', 'like', "%{$search}%");
        });
    }

    if (($filters['action'] ?? null) === 'forced_open') {
        $query->where('method', 'alarm');
    } elseif (($filters['action'] ?? null) === 'door') {
        $query->where('method', '!=', 'alarm');
    }

    if (! empty($filters['date'])) {
        $query->whereDate('at', $filters['date']);
    }

    $safeCell = static function ($value): string {
        $value = (string) ($value ?? '');

        return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1
            ? "'" . $value
            : $value;
    };

    return response()->streamDownload(function () use ($query, $safeCell) {
        $output = fopen('php://output', 'w');

        if ($output === false) {
            throw new \RuntimeException('Tidak dapat membuat file CSV.');
        }

        fwrite($output, "\xEF\xBB\xBF");



        fputcsv($output, [
            'Waktu',
            'Pengguna',
            'Peran',
            'Modul',
            'Aksi',
            'Keterangan',
            'Alamat IP',
        ], ';', '"', '');

        foreach ($query->cursor() as $log) {
            $action = $log->method === 'alarm'
                ? 'Pintu dibuka paksa'
                : 'Pintu';

            $time = $log->at->isToday()
                ? $log->at->format('H.i')
                : $log->at->format('d/m/Y H.i');

            fputcsv($output, array_map($safeCell, [
                $time,
                $log->name,
                $log->role,
                'Smart Lock',
                $action,
                $log->reason,
                '-',
            ]), ';', '"', '');
        }

        foreach ($query->cursor() as $log) {
            $action = $log->method === 'alarm'
                ? 'Pintu dibuka paksa'
                : 'Pintu';

            $time = $log->at->isToday()
                ? $log->at->format('H.i')
                : $log->at->format('d/m/Y H.i');

            fputcsv($output, array_map($safeCell, [
                $time,
                $log->name,
                $log->role,
                'Smart Lock',
                $action,
                $log->reason,
                '-',
            ]), ',', '"', '');
        }

        fclose($output);
    }, 'audit-log-' . now()->format('Ymd-His') . '.csv', [
        'Cache-Control' => 'private, no-store',
        'Content-Type' => 'text/csv; charset=UTF-8',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->name('history.audit.export');

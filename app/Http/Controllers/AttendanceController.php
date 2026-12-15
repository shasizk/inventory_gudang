<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    private const CHECK_IN_START_HOUR = 8;
    private const CHECK_OUT_START_HOUR = 16;
    private const CHECK_OUT_START_MINUTE = 00;

    public function index(Request $request)
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'role' => ['nullable', Rule::in(['teknisi', 'noc'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $date = $filters['date'] ?? now()->toDateString();

        $user = $request->user();
        $canViewAll = $this->canViewAll($user);
        $query = User::query()
            ->whereRaw('LOWER(role) IN (?, ?)', ['teknisi', 'noc']);

        if (! $canViewAll) {
            $query->whereKey($user->id);
        } else {
            if (! empty($filters['role'])) {
                $query->whereRaw('LOWER(role) = ?', [$filters['role']]);
            }

            if (! empty($filters['q'])) {
                $query->where('name', 'like', '%' . $filters['q'] . '%');
            }
        }

        $forDate = fn ($attendances) => $attendances->whereDate('attendance_date', $date);
        $total = (clone $query)->count();
        $present = (clone $query)->whereHas('attendances', $forDate)->count();
        $late = (clone $query)->whereHas('attendances', function ($attendances) use ($date, $forDate) {
            $forDate($attendances)->where('check_in_at', '>', $date . ' ' . sprintf('%02d:00:00', self::CHECK_IN_START_HOUR));
        })->count();
        $pendingCheckout = (clone $query)->whereHas('attendances', function ($attendances) use ($forDate) {
            $forDate($attendances)->whereNull('check_out_at');
        })->count();
        $complete = (clone $query)->whereHas('attendances', function ($attendances) use ($forDate) {
            $forDate($attendances)->whereNotNull('check_out_at');
        })->count();
        $attendance = $query
            ->with(['attendances' => $forDate])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();
        $todayAttendance = Attendance::where('user_id', $user->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->first();

        return view('pages.absensi.index', [
            'attendance' => $attendance,
            'attendanceDate' => $date,
            'todayAttendance' => $todayAttendance,
            'canSubmit' => in_array(strtolower((string) $user->role), ['teknisi', 'noc'], true),
            'canViewAll' => $canViewAll,
            'checkoutAllowed' => now()->greaterThanOrEqualTo($this->checkOutOpensAt()),
            'checkoutStartTime' => $this->checkOutOpensAt()->format('H:i'),
            'checkInStartTime' => sprintf('%02d:00', self::CHECK_IN_START_HOUR),
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'pendingCheckout' => $pendingCheckout,
            'absent' => $total - $present,
            'complete' => $complete,
        ]);
    }

    public function monthlyReport(Request $request)
    {
        abort_unless($this->canViewAll($request->user()), 403);

        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();
        $filename = 'rekap-absensi-' . now()->format('Y-m') . '.csv';

        return response()->streamDownload(function () use ($start, $end) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Tanggal', 'Nama', 'Peran', 'Check-in', 'Lokasi check-in', 'Check-out', 'Lokasi check-out', 'Durasi', 'Status']);

            Attendance::query()
                ->with('user')
                ->whereBetween('attendance_date', [$start, $end])
                ->whereHas('user', fn ($users) => $users->whereRaw('LOWER(role) IN (?, ?)', ['teknisi', 'noc']))
                ->orderBy('attendance_date')
                ->orderBy('id')
                ->chunk(500, function ($records) use ($output) {
                    foreach ($records as $record) {
                        $late = $record->check_in_at->format('H:i') > sprintf('%02d:00', self::CHECK_IN_START_HOUR);
                        $status = $record->check_out_at ? 'Lengkap' : 'Belum check-out';
                        if ($late) {
                            $status .= ', terlambat';
                        }

                        fputcsv($output, [
                            $record->attendance_date->format('Y-m-d'),
                            $this->spreadsheetSafe($record->user->name),
                            $this->spreadsheetSafe($record->user->role),
                            $record->check_in_at->format('H:i'),
                            $this->formatLocation($record->check_in_latitude, $record->check_in_longitude),
                            $record->check_out_at?->format('H:i') ?? '',
                            $this->formatLocation($record->check_out_latitude, $record->check_out_longitude),
                            $record->check_out_at ? $record->check_in_at->diff($record->check_out_at)->format('%H:%I') : '',
                            $status,
                        ]);
                    }
                });

            fclose($output);
        }, $filename, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function checkIn(Request $request)
    {
        $user = $request->user();
        $this->authorizeAttendance($user);
        $validated = $this->validatedEvidence($request);
        $now = now();
        $photoPath = $request->file('photo')->store('attendance/' . $now->toDateString(), 'local');

        if (! $photoPath) {
            return back()->withInput()->with('error', 'Foto gagal disimpan. Coba ambil foto lagi.');
        }

        try {
            Attendance::create([
                'user_id' => $user->id,
                'attendance_date' => $now->toDateString(),
                'check_in_at' => $now,
                'check_in_photo' => $photoPath,
                'check_in_latitude' => $validated['latitude'] ?? null,
                'check_in_longitude' => $validated['longitude'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk('local')->delete($photoPath);

            return back()->with('error', 'Anda sudah melakukan check-in hari ini.');
        }

        return back()->with('success', 'Check-in berhasil dicatat dengan foto bukti.');
    }

    public function checkOut(Request $request)
    {
        $user = $request->user();
        $this->authorizeAttendance($user);
        $validated = $this->validatedEvidence($request);
        $photoPath = null;

        try {
            $result = DB::transaction(function () use ($request, $user, $validated, &$photoPath) {
                $now = now();
                if ($now->lt($this->checkOutOpensAt($now))) {
                    return 'too_early';
                }

                $attendance = Attendance::where('user_id', $user->id)
                    ->whereDate('attendance_date', $now->toDateString())
                    ->lockForUpdate()
                    ->first();

                if (! $attendance) {
                    return 'missing';
                }

                if ($attendance->check_out_at) {
                    return 'complete';
                }

                $photoPath = $request->file('photo')->store('attendance/' . $now->toDateString(), 'local');
                if (! $photoPath) {
                    throw new \RuntimeException('Foto gagal disimpan. Coba ambil foto lagi.');
                }

                $attendance->update([
                    'check_out_at' => $now,
                    'check_out_photo' => $photoPath,
                    'check_out_latitude' => $validated['latitude'] ?? null,
                    'check_out_longitude' => $validated['longitude'] ?? null,
                ]);

                return 'saved';
            });
        } catch (\Throwable $exception) {
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }

            throw $exception;
        }

        if ($result === 'missing') {
            return back()->with('error', 'Anda harus check-in terlebih dahulu sebelum check-out.');
        }

        if ($result === 'too_early') {
            return back()->with('error', 'Check-out baru dapat dilakukan mulai pukul ' . $this->checkOutOpensAt()->format('H:i') . '.');
        }

        if ($result === 'complete') {
            return back()->with('error', 'Anda sudah melakukan check-out hari ini.');
        }

        return back()->with('success', 'Check-out berhasil dicatat dengan foto bukti.');
    }

    public function photo(Request $request, Attendance $attendance, string $type)
    {
        abort_unless(in_array($type, ['check-in', 'check-out'], true), 404);
        abort_unless($this->canViewAll($request->user()) || $attendance->user_id === $request->user()->id, 403);

        $path = $type === 'check-in' ? $attendance->check_in_photo : $attendance->check_out_photo;
        abort_if(! $path || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatedEvidence(Request $request): array
    {
        return $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'consent' => ['accepted'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ], [
            'photo.required' => 'Ambil foto bukti terlebih dahulu.',
            'photo.image' => 'Bukti harus berupa gambar.',
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
            'consent.accepted' => 'Setujui penyimpanan foto bukti sebelum mengirim absensi.',
            'latitude.required_with' => 'Koordinat lokasi tidak lengkap.',
            'latitude.between' => 'Koordinat lintang tidak valid.',
            'longitude.required_with' => 'Koordinat lokasi tidak lengkap.',
            'longitude.between' => 'Koordinat bujur tidak valid.',
        ]);
    }

    private function formatLocation(mixed $latitude, mixed $longitude): string
    {
        return $latitude === null || $longitude === null
            ? ''
            : number_format((float) $latitude, 6, '.', '') . ', ' . number_format((float) $longitude, 6, '.', '');
    }

    private function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
    }

    private function authorizeAttendance(User $user): void
    {
        abort_unless(in_array(strtolower((string) $user->role), ['teknisi', 'noc'], true), 403, 'Hanya akun Teknisi dan NOC yang dapat mencatat absensi.');
    }

    private function canViewAll(User $user): bool
    {
        return in_array(strtolower((string) $user->role), ['owner', 'admin'], true);
    }

    private function checkOutOpensAt(?\Illuminate\Support\Carbon $now = null): \Illuminate\Support\Carbon
    {
        return ($now ?? now())->copy()
            ->startOfDay()
            ->setTime(self::CHECK_OUT_START_HOUR, self::CHECK_OUT_START_MINUTE);
    }
}

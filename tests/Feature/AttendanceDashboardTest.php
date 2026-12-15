<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_dashboard_includes_absent_staff_and_attendance_summary(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $admin = $this->user('Admin Absensi', 'Admin');
        $onTime = $this->user('Teknisi Tepat Waktu', 'Teknisi');
        $late = $this->user('NOC Terlambat', 'NOC');
        $absent = $this->user('Teknisi Belum Hadir', 'Teknisi');
        $this->user('Admin Lain', 'Admin');

        Attendance::create([
            'user_id' => $onTime->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 08:00:00',
            'check_in_photo' => 'attendance/on-time.jpg',
            'check_in_latitude' => -6.2000000,
            'check_in_longitude' => 106.8166660,
            'check_out_at' => '2026-12-08 16:00:00',
            'check_out_photo' => 'attendance/on-time-out.jpg',
        ]);
        Attendance::create([
            'user_id' => $late->id,
            'attendance_date' => '2026-12-08',
            'check_in_at' => '2026-12-08 08:15:00',
            'check_in_photo' => 'attendance/late.jpg',
        ]);

        $response = $this->actingAs($admin)->get('/absensi?date=2026-12-08');

        $response->assertOk()
            ->assertSee($onTime->name)
            ->assertSee($late->name)
            ->assertSee($absent->name)
            ->assertSee('Belum hadir')
            ->assertSee('Terlambat')
            ->assertSee('106.816666');

        $this->assertSame(3, $response->viewData('total'));
        $this->assertSame(2, $response->viewData('present'));
        $this->assertSame(1, $response->viewData('late'));
        $this->assertSame(1, $response->viewData('pendingCheckout'));
        $this->assertSame(1, $response->viewData('absent'));
        $this->assertSame(1, $response->viewData('complete'));
    }

    public function test_technician_opens_the_attendance_capture_screen_without_the_admin_table(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $technician = $this->user('Teknisi Absensi', 'Teknisi');

        $this->actingAs($technician)
            ->get('/absensi')
            ->assertOk()
            ->assertSee('faceMessage()', false)
            ->assertSee('Ambil foto &amp; check-in', false)
            ->assertSee('x-ref="video"', false)
            ->assertDontSee('capture="user"', false)
            ->assertDontSee('Belum ada staf Teknisi atau NOC')
            ->assertDontSee('Rekap bulan ini');
    }

    public function test_monthly_attendance_report_is_limited_to_admins(): void
    {
        Carbon::setTestNow('2026-12-08 10:00:00');
        $admin = $this->user('Admin Absensi', 'Admin');
        $technician = $this->user('=1+1', 'Teknisi');
        Attendance::create([
            'user_id' => $technician->id,
            'attendance_date' => '2026-12-01',
            'check_in_at' => '2026-12-01 08:00:00',
            'check_in_photo' => 'attendance/december.jpg',
        ]);

        $report = $this->actingAs($admin)
            ->get('/absensi/rekap-bulanan')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString("'=1+1", $report->streamedContent());

        $this->actingAs($technician)
            ->get('/absensi/rekap-bulanan')
            ->assertForbidden();
    }

    public function test_check_in_saves_location_when_the_browser_provides_it(): void
    {
        Carbon::setTestNow('2026-12-08 09:00:00');
        Storage::fake('local');
        $technician = $this->user('Teknisi Lokasi', 'Teknisi');

        $this->actingAs($technician)
            ->post('/absensi/check-in', [
                'photo' => UploadedFile::fake()->image('attendance.jpg'),
                'consent' => '1',
                'latitude' => '-6.2',
                'longitude' => '106.816666',
            ])
            ->assertRedirect();

        $attendance = Attendance::where('user_id', $technician->id)->firstOrFail();
        $this->assertEqualsWithDelta(-6.2, (float) $attendance->check_in_latitude, 0.000001);
        $this->assertEqualsWithDelta(106.816666, (float) $attendance->check_in_longitude, 0.000001);
        Storage::disk('local')->assertExists($attendance->check_in_photo);
    }

    private function user(string $name, string $role): User
    {
        return User::factory()->create([
            'name' => $name,
            'username' => strtolower(str_replace(' ', '.', $name)),
            'phone' => '08123456789',
            'role' => $role,
        ]);
    }
}

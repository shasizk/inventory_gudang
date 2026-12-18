<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class AuditActivityLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_changes_are_recorded_and_available_in_audit_filters(): void
    {
        $admin = User::factory()->create([
            'username' => 'audit-admin',
            'phone' => '08123456789',
            'role' => 'Admin',
        ]);
        $this->actingAs($admin);

        $category = Category::create([
            'code' => 'AUDIT',
            'name' => 'Audit Test',
        ]);

        $this->put(route('stok.update'), [
            'category_id' => $category->id,
            'item_name' => 'Audit Item',
            'min_stock' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'user_name' => $admin->name,
            'module' => 'Barang keluar',
            'action' => 'update',
        ]);

        $this->get(route('history.audit', [
            'module' => 'Barang keluar',
            'action' => 'update',
        ]))
            ->assertOk()
            ->assertSee('Ubah data')
            ->assertSee('stok.update');

        $csv = $this->get(route('history.audit.export', [
            'module' => 'Barang keluar',
            'action' => 'update',
            'format' => 'csv',
        ]))->assertOk();
        $this->assertSame(1, substr_count($csv->streamedContent(), 'stok.update'));

        $excel = $this->get(route('history.audit.export', [
            'module' => 'Barang keluar',
            'action' => 'update',
            'format' => 'xlsx',
        ]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'audit-xlsx-test-');
        $this->assertNotFalse($path);

        try {
            file_put_contents($path, $excel->getContent());
            $zip = new ZipArchive;
            $this->assertNotFalse($zip->open($path));

            $worksheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $styles = $zip->getFromName('xl/styles.xml');
            $zip->close();

            $this->assertIsString($worksheet);
            $this->assertStringContainsString('Audit Log Sistem', $worksheet);
            $this->assertStringContainsString('stok.update', $worksheet);
            $this->assertStringContainsString($admin->name, $worksheet);
            $this->assertStringContainsString('width="56"', $worksheet);
            $this->assertStringContainsString('<autoFilter', $worksheet);
            $this->assertIsString($styles);
            $this->assertNotFalse(simplexml_load_string($worksheet));
            $this->assertNotFalse(simplexml_load_string($styles));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->assertSame(1, AuditLog::query()
            ->where('module', 'Barang keluar')
            ->where('action', 'update')
            ->count());
    }

    public function test_smart_lock_events_are_also_recorded_in_audit_log(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'audit-admin',
            'phone' => '08123456789',
            'role' => 'Admin',
        ]));

        $this->postJson('/api/door/log', [
            'event' => 'alarm_forced',
            'door' => 'gudang',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'Smart Lock',
            'action' => 'forced_open',
            'description' => 'Pintu dibuka paksa!',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\IncomingItem;
use App\Models\SerialNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class ReportPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_page_renders_without_attendance_data(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'admin.test',
            'phone' => '08123456789',
            'role' => 'Admin',
        ]));

        $this->get('/laporan')
            ->assertOk()
            ->assertSee('Pratinjau')
            ->assertSee('Absensi')
            ->assertSee('Ekspor dokumen');
    }

    public function test_excel_export_contains_formatted_workbook_parts(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'admin.test',
            'phone' => '08123456789',
            'role' => 'Admin',
        ]));

        $category = Category::create([
            'code' => 'XLSX',
            'name' => 'Kategori XLSX',
        ]);
        $serial = SerialNumber::create([
            'sn_no' => 'INTERNAL-XLSX-001',
            'serial' => 'SN-XLSX-001',
            'item_name' => 'Barang Uji Excel',
            'category_id' => $category->id,
            'source' => 'pabrik',
            'status' => 'gudang',
        ]);
        IncomingItem::create([
            'serial_number_id' => $serial->id,
            'category_id' => $category->id,
            'item_name' => $serial->item_name,
            'qty' => 1,
            'supplier' => 'Supplier XLSX',
            'received_at' => now(),
        ]);

        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive is required for XLSX export.');
        }

        $response = $this->get(route('laporan.export', [
            'format' => 'xlsx',
            'sections' => ['mutasi', 'stok'],
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'inventory-xlsx-test-');
        $this->assertNotFalse($path);

        try {
            file_put_contents($path, $response->getContent());
            $zip = new ZipArchive();
            $this->assertNotFalse($zip->open($path));

            $workbook = $zip->getFromName('xl/workbook.xml');
            $styles = $zip->getFromName('xl/styles.xml');
            $worksheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $hasExtraWorksheet = $zip->locateName('xl/worksheets/sheet2.xml') !== false;
            $zip->close();

            $this->assertIsString($workbook);
            $this->assertStringContainsString('sheet name="Laporan"', $workbook);
            $this->assertFalse($hasExtraWorksheet);
            $this->assertIsString($styles);
            $this->assertStringContainsString('<cellXfs', $styles);
            $this->assertIsString($worksheet);
            $this->assertNotFalse(simplexml_load_string($styles));
            $this->assertNotFalse(simplexml_load_string($worksheet));
            $this->assertStringContainsString('Riwayat Barang', $worksheet);
            $this->assertStringContainsString('Stok Barang', $worksheet);
            $this->assertStringContainsString('Barang Uji Excel', $worksheet);
            $this->assertStringContainsString('SN-XLSX-001', $worksheet);
            $this->assertStringContainsString('<cols>', $worksheet);
            $this->assertStringContainsString('state="frozen"', $worksheet);
            $this->assertStringNotContainsString('<autoFilter', $worksheet);
            $this->assertStringContainsString('orientation="landscape"', $worksheet);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

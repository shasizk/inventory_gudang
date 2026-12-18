<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\IncomingItem;
use App\Models\SerialNumber;
use App\Models\StockSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPurchaseAdviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_recommends_only_the_quantity_needed_to_reach_minimum_stock(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'owner-test',
            'phone' => '08123456789',
            'role' => 'Admin',
        ]));

        $category = Category::create([
            'code' => 'BUY',
            'name' => 'Kategori Pengadaan',
        ]);
        $serial = SerialNumber::create([
            'sn_no' => 'INTERNAL-BUY-001',
            'serial' => 'SN-BUY-001',
            'item_name' => 'Kabel Jaringan',
            'category_id' => $category->id,
            'source' => 'pabrik',
            'status' => 'gudang',
        ]);
        IncomingItem::create([
            'serial_number_id' => $serial->id,
            'category_id' => $category->id,
            'item_name' => $serial->item_name,
            'qty' => 1,
            'supplier' => 'Supplier Uji',
            'received_at' => now(),
        ]);
        StockSetting::create([
            'category_id' => $category->id,
            'item_name' => $serial->item_name,
            'min_stock' => 4,
            'unit' => 'unit',
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Prioritas pengadaan')
            ->assertSee('Kabel Jaringan')
            ->assertSee('Tambah 3 unit')
            ->assertSee('1 / 4 unit');
    }
}

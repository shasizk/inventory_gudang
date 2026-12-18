<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\IncomingItem;
use App\Models\OutgoingItem;
use App\Models\SerialNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardCirculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_circulation_endpoint_returns_daily_incoming_and_outgoing_for_selected_range(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 14:00:00'));

        try {
            $this->actingAs(User::factory()->create([
                'username' => 'dashboard-test',
                'phone' => '08123456789',
                'role' => 'Admin',
            ]));

            $category = Category::create([
                'code' => 'CHART',
                'name' => 'Kategori Grafik',
            ]);

            $todaySerial = $this->createSerial($category->id, 'CHART-TODAY', 'Kabel Hari Ini');
            $yesterdaySerial = $this->createSerial($category->id, 'CHART-YESTERDAY', 'Kabel Kemarin');
            $oldSerial = $this->createSerial($category->id, 'CHART-OLD', 'Kabel Lama');

            IncomingItem::create([
                'serial_number_id' => $todaySerial->id,
                'category_id' => $category->id,
                'item_name' => $todaySerial->item_name,
                'qty' => 2,
                'supplier' => 'Supplier Grafik',
                'received_at' => today()->setTime(10, 0),
            ]);
            IncomingItem::create([
                'serial_number_id' => $yesterdaySerial->id,
                'category_id' => $category->id,
                'item_name' => $yesterdaySerial->item_name,
                'qty' => 3,
                'supplier' => 'Supplier Grafik',
                'received_at' => today()->subDay()->setTime(10, 0),
            ]);

            OutgoingItem::create([
                'serial_number_id' => $todaySerial->id,
                'source' => 'scan',
                'created_by' => 'Admin Grafik',
                'role' => 'admin',
                'created_at' => today()->setTime(11, 0),
            ]);
            $oldOutgoing = OutgoingItem::create([
                'serial_number_id' => $oldSerial->id,
                'source' => 'scan',
                'created_by' => 'Admin Grafik',
                'role' => 'admin',
            ]);
            DB::table('outgoing_items')
                ->where('id', $oldOutgoing->id)
                ->update(['created_at' => today()->subDays(8)->setTime(11, 0)]);

            $response = $this->getJson(route('ajax.stats.circulation', ['range' => '7d']))
                ->assertOk()
                ->assertJsonCount(7, 'labels')
                ->assertJsonCount(7, 'in')
                ->assertJsonCount(7, 'out')
                ->assertJsonPath('in.5', 3)
                ->assertJsonPath('in.6', 2)
                ->assertJsonPath('out.6', 1);

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_circulation_endpoint_rejects_unsupported_ranges(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'dashboard-test',
            'phone' => '08123456789',
            'role' => 'Admin',
        ]));

        $this->getJson(route('ajax.stats.circulation', ['range' => '999d']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('range');
    }

    private function createSerial(int $categoryId, string $serial, string $name): SerialNumber
    {
        return SerialNumber::create([
            'sn_no' => 'INTERNAL-'.$serial,
            'serial' => $serial,
            'item_name' => $name,
            'category_id' => $categoryId,
            'source' => 'pabrik',
            'status' => 'gudang',
        ]);
    }
}

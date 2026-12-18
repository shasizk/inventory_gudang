<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Category;
use App\Models\IncomingItem;
use App\Models\RfidCard;
use App\Models\SerialNumber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorrowingPartialReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_borrower_barcode_is_required_and_partial_returns_keep_only_unreturned_items_active(): void
    {
        $this->actingAs(User::factory()->create([
            'username' => 'admin-test',
            'phone' => '081234567890',
            'role' => 'Admin',
        ]));

        $category = Category::create([
            'code' => 'TEST',
            'name' => 'Kategori Test',
        ]);

        RfidCard::create([
            'uid' => 'TEST-CARD-001',
            'name' => 'Test Member',
            'role' => 'teknisi',
            'active' => true,
            'member_number' => 'MEM-TEST-001',
        ]);

        foreach (['SN-TEST-001', 'SN-TEST-002'] as $index => $code) {
            $serial = SerialNumber::create([
                'sn_no' => 'INTERNAL-' . ($index + 1),
                'serial' => $code,
                'item_name' => 'Alat Test ' . ($index + 1),
                'category_id' => $category->id,
                'source' => 'pabrik',
                'status' => 'gudang',
            ]);

            IncomingItem::create([
                'serial_number_id' => $serial->id,
                'category_id' => $category->id,
                'item_name' => $serial->item_name,
                'qty' => 1,
                'supplier' => 'Supplier Test',
                'received_at' => now(),
            ]);
        }

        $borrowingResponse = $this->postJson(route('peminjaman.store'), [
            'member_number' => 'MEM-TEST-001',
            'serials' => ['SN-TEST-001', 'SN-TEST-002'],
            'due_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated();

        $borrowingId = $borrowingResponse->json('borrowing.id');
        $returnUrl = route('peminjaman.return', $borrowingId);

        $this->get(route('stok.index'))
            ->assertOk()
            ->assertViewHas('stocks', fn ($stocks) =>
                $stocks->whereIn('name', ['Alat Test 1', 'Alat Test 2'])
                    ->every(fn ($stock) => $stock->stock === 0)
            );
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['stock_total'] === 0);

        $this->putJson($returnUrl, [
            'member_barcode' => 'OTHER-MEMBER|OTHERNAME',
            'serials' => ['SN-TEST-001'],
        ])->assertUnprocessable();

        $this->putJson($returnUrl, [
            'member_barcode' => 'MEM-TEST-001|TESTMEMBER',
            'serials' => ['SN-TEST-001'],
        ])->assertOk()
            ->assertJsonPath('fully_returned', false)
            ->assertJsonPath('remaining_serials.0', 'SN-TEST-002');

        $this->get(route('stok.index'))
            ->assertOk()
            ->assertViewHas('stocks', fn ($stocks) =>
                $stocks->firstWhere('name', 'Alat Test 1')?->stock === 1
                && $stocks->firstWhere('name', 'Alat Test 2')?->stock === 0
            );
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['stock_total'] === 1);

        $this->get(route('laporan.index'))
            ->assertOk()
            ->assertViewHas('report.mutasi', fn ($mutations) =>
                $mutations->contains(fn ($row) => $row['type'] === 'Barang dipinjam')
                && $mutations->contains(fn ($row) => $row['type'] === 'Barang dikembalikan')
            );

        $borrowing = Borrowing::with('items')->findOrFail($borrowingId);
        $returnedItem = $borrowing->items->firstWhere(
            'serial_number_id',
            SerialNumber::where('serial', 'SN-TEST-001')->value('id')
        );
        $remainingItem = $borrowing->items->firstWhere(
            'serial_number_id',
            SerialNumber::where('serial', 'SN-TEST-002')->value('id')
        );

        $this->assertNull($borrowing->returned_at);
        $this->assertNotNull($returnedItem->returned_at);
        $this->assertSame('admin-test', $returnedItem->returned_by);
        $this->assertNull($remainingItem->returned_at);
        $this->assertSame('gudang', SerialNumber::where('serial', 'SN-TEST-001')->value('status'));
        $this->assertSame('dipinjam', SerialNumber::where('serial', 'SN-TEST-002')->value('status'));
        $this->get(route('barang-keluar.index'))
            ->assertOk()
            ->assertSee('Barang dipinjam')
            ->assertSee('SN-TEST-001');
        $this->get(route('barang-masuk.index'))
            ->assertOk()
            ->assertSee('Barang dikembalikan')
            ->assertSee('SN-TEST-001');
        $this->get(route('peminjaman.index'))
            ->assertOk()
            ->assertSee('Proses pengembalian')
            ->assertSee('Scan barcode anggota peminjam');

        $this->putJson($returnUrl, [
            'member_barcode' => 'MEM-TEST-001|TESTMEMBER',
            'serials' => ['SN-TEST-002'],
        ])->assertOk()
            ->assertJsonPath('fully_returned', true)
            ->assertJsonPath('remaining_serials', []);

        $this->assertNotNull(Borrowing::findOrFail($borrowingId)->returned_at);
        $this->assertSame('gudang', SerialNumber::where('serial', 'SN-TEST-002')->value('status'));
        $this->get(route('stok.index'))
            ->assertOk()
            ->assertViewHas('stocks', fn ($stocks) =>
                $stocks->whereIn('name', ['Alat Test 1', 'Alat Test 2'])
                    ->every(fn ($stock) => $stock->stock === 1)
            );
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['stock_total'] === 2);
    }
}

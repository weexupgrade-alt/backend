<?php

namespace Tests\Commands;

use App\BulkOutboundOrderDeliveryItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class MoveBulkOutboundNewBarcodeToTableCommandTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandle()
    {
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'count' => 1,
            'new_barcode' => '123456789',
        ]);
        $this->artisan('move:bulk-outbound-new-barcode-to-table')->assertExitCode(0);

        // 断言数据已经写入到了新的表里面
        $this->assertDatabaseHas('bulk_outbound_order_delivery_item_new_barcodes', [
            'new_barcode' => '123456789',
            'count' => 1,
        ]);
    }
}

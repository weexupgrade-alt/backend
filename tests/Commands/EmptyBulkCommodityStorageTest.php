<?php

namespace Tests\Commands;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Warehouse;
use Tests\TestCase;

class EmptyBulkCommodityStorageTest extends TestCase
{
    /**
     * @test
     * @return void
     */
    public function itEmptyBulkCommodityHandle()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $this->mock("dispatch_service", function ($mock) {
            $mock->shouldReceive('bulkStorageTouch')->withAnyArgs();
        });

        $userId = 100;
        $warehouse = factory(Warehouse::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => $userId,
        ]);
        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $userId,
            'released_at' => null
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
        ]);
        $items = factory(BulkStorageBoxItem::class, 2)->create([
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 0,
        ]);

        /*$this->artisan('empty:bulk-commodity-storage --warehouseid=' . $warehouse->id . ' --save=2 ');
        $this->assertNull($bulkStorageHistory->released_at);
        $bulkStorageHistory->refresh();
        $this->assertNotNull($bulkStorageHistory->released_at);
        $warehouse->forceDelete();
        $bulkWarehouseStorage->delete();
        $bulkStorageHistory->delete();
        $bulkStorageBox->delete();
        $bulkStorageBoxItem->delete();
        foreach ($items as $item) {
            $item->delete();
        }*/
    }
}

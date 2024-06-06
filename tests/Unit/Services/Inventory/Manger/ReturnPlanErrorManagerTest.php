<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use Database\Seeders\TestingSeeder;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class ReturnPlanErrorManagerTest extends FeatureTestCase
{
    /**
     * 测试换标上架操作
     */
    public function testDoInventorySuccess()
    {
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);
        $warehouseId = 1;

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkCommodity->transferCount = 1;

        factory(BulkStorageBoxItem::class)->create([
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container->id,
            ])->id,
            'mounted_count' => 1,
        ]);
        $bulkCommodityWarehouse = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $warehouseId,
        ])->first();
        $bulkCommodityWarehouse->update([
            'total_mounted_count' => 1
        ]);

        $manager = $bulkCommodity->getInventoryManager(
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR
        );
        $manager->setExternalData([
            'tracking' => 'test-tracking',
            'warehouse_id' => $warehouseId,
        ]);
        $manager->setMeta(['action' => 'error-change-bar-code']);
        $manager->doInventory();

        // 大宗多了一个库存
        $this->assertEquals(2, $bulkCommodityWarehouse->refresh()->total_mounted_count);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulkCommodity->id)
            ->latest()
            ->first();

        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(1, $log->add_quantity);
        $this->assertEquals(1, $log->before_quantity);
        $this->assertEquals(2, $log->after_quantity);
        $this->assertEquals($bulkCommodity->user_id, $log->user_id);
    }
}

<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntryError;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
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
        $container = WarehousesStorage::query()->where([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_transport' => false,
            'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
        ])->whereNull('commodity_id')->orderByDesc('id')->first();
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
        $now = Carbon::now();
        $storageBatch = factory(BulkWarehousesPutStorageBatch::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::CHANGE_METHOD_RETURN_PLAN_ERROR,
        ]);
        $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
            'user_id' => 80000,
            'barcode' => 'abc_barcode',
            'new_barcode' => $bulkCommodity->barCode,
            'count' => 1,
        ]);
        $returnPlanEntryError->state = ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE;
        $returnPlanEntryError->save();

        $manager = $bulkCommodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR);
        $manager->setExternalData([
            'source_id' => $returnPlanEntryError->id,
            'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
            'storageBatch' => $storageBatch,
            'warehouse_id' => $warehouseId,
            'now' => $now,
            'count' => 1,
        ]);
        $manager->setStorageArea($container->storage_area); // 设置区域
        $manager->setMaxcount(100);  // 最大发货数量
        $manager->setContainerId($container->container_id);  // 储位编号
        $manager->doInventory();

        // 大宗多了一个库存
        $this->assertEquals(2, $bulkCommodityWarehouse->refresh()->total_mounted_count);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulkCommodity->id)
            ->latest()
            ->first();

        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR, $log->change_method);
        $this->assertEquals(1, $log->add_quantity);
        $this->assertEquals(1, $log->before_quantity);
        $this->assertEquals(2, $log->after_quantity);
        $this->assertEquals($bulkCommodity->user_id, $log->user_id);
    }
}

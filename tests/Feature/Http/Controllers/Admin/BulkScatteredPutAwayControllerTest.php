<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkScatteredPutAwayController.php
 */
class BulkScatteredPutAwayControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testQuery()
    {
        $warehouseId = 1;
        $barCode = 'Y-901-3M';
        $commodity = factory(BulkCommodity::class)->create([
            'barCode' => $barCode
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
            'mounted_count' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'warehouseId' => $warehouseId,
                    'barCode' => $barCode,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scattered-query
             * method = GET
             * body = [{"warehouseId":"2","barCode":"Y-901-3M"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-scattered-query', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 零星上架-普通上架到指定储位
     * @return void
     */
    public function testChangeAddNormal()
    {
        $warehouseId = 1;
        $commodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
        ]);

        $response = $this->adminSignIn()->json('POST', 'admin/bulk-scattered-change', [
            'container_id' => $bulkWarehouseStorage->id,
            'count' => 1,
            'change-method' => 'add',
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
        ]);
        $response->assertStatus(200);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $commodity->id)
            ->latest()
            ->first();
        $this->assertEquals(BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_SCATTERED_CHANGE, $log->event);
        $this->assertEquals(1, $log->add_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(101, $log->after_quantity);
        $this->assertEquals($commodity->user_id, $log->user_id);

        // 断言库存
        $commodity->refresh();
        $this->assertEquals(101, $commodity->availableCount($warehouseId));
    }

    /**
     * 零星上架-特殊类型上架到新储位
     * @return void
     */
    public function testChangeAddWithOutContainer()
    {
        $warehouseId = 1;
        $commodity = factory(BulkCommodity::class)->create();

        //构建一个空储位
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);

        $response = $this->adminSignIn()->json('POST', 'admin/bulk-scattered-change', [
            'count' => 1,
            'change-method' => 'add',
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
        ]);
        $response->assertStatus(200);

        $container->refresh();

        // 储位是否被占用
        $this->assertEquals(BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY, $container->source);
        $this->assertEquals($commodity->user_id, $container->user_id);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $commodity->id)
            ->latest()
            ->first();
        $this->assertEquals(BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_SCATTERED_CHANGE, $log->event);
        $this->assertEquals(1, $log->add_quantity);
        $this->assertEquals(0, $log->before_quantity);
        $this->assertEquals(1, $log->after_quantity);
        $this->assertEquals($commodity->user_id, $log->user_id);

        // 断言库存
        $commodity->refresh();
        $this->assertEquals(1, $commodity->availableCount($warehouseId));
    }

    /**
     * 零星下架-从指定储位下架
     * @return void
     */
    public function testChangeDeduceNormal()
    {
        $warehouseId = 1;
        $commodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
        ]);

        $response = $this->adminSignIn()->json('POST', 'admin/bulk-scattered-change', [
            'container_id' => $bulkWarehouseStorage->id,
            'count' => 2,
            'change-method' => 'deduce',
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
        ]);
        $response->assertStatus(200);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $commodity->id)
            ->latest()
            ->first();
        $this->assertEquals(BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_SCATTERED_CHANGE, $log->event);
        $this->assertEquals(2, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(98, $log->after_quantity);
        $this->assertEquals($commodity->user_id, $log->user_id);

        // 断言库存
        $commodity->refresh();
        $this->assertEquals(98, $commodity->availableCount($warehouseId));
    }
}

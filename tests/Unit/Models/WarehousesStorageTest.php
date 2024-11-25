<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\WarehouseStorageBox;
use App\WarehouseStorageHistory;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\FeatureTestCase;
use Tests\TestCase;
use Mockery\MockInterface;
use Illuminate\Foundation\Testing\WithFaker;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Models\WarehouseStoragePutawayHoldLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class WarehousesStorageTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * @test
     * @group warehouses-storage-base-data-test
     * @return void
     */
    public function testBaseDataTest()
    {
        $model = new WarehouseStorage();
        $getAvailableStatusName = $model->getAvailableStatusName();
        $getAvailableStatusName = array_keys($getAvailableStatusName);
        $this->assertTrue(in_array(WarehouseStorage::AVAILABLE_STATUS_OCCUPY, $getAvailableStatusName));
        $this->assertTrue(in_array(WarehouseStorage::AVAILABLE_STATUS_NOT_OCCUPY, $getAvailableStatusName));

        // --------------
        $getCapacityStatusName = $model->getCapacityStatusName();
        $getCapacityStatusName = array_keys($getCapacityStatusName);
        $this->assertTrue(in_array(WarehouseStorage::CAPACITY_STATUS_FULL, $getCapacityStatusName));
        $this->assertTrue(in_array(WarehouseStorage::CAPACITY_STATUS_NOT_FULL, $getCapacityStatusName));
        $this->assertTrue(in_array(WarehouseStorage::CAPACITY_STATUS_EMPTY, $getCapacityStatusName));
        $this->assertTrue(in_array(WarehouseStorage::CAPACITY_STATUS_OVERSHOOT, $getCapacityStatusName));
    }

    /**
     * @test
     * @group test-warehouse-storage-get-capacity-status-test
     * @return void
     */
    public function testGetCapacityStatus()
    {
        $commodity1 = factory(Commodity::class)->create();
        // 查找一个储位
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 0,
        ]);

        $status = $containerRack->getCapacityStatus();
        $this->assertEquals(WarehouseStorage::CAPACITY_STATUS_EMPTY, $status);

        // 修改数据，拿出来一个 未满的数据
        $containerRack->maxcount = 10;
        $containerRack->save();

        $status = $containerRack->getCapacityStatus();
        $this->assertEquals(WarehouseStorage::CAPACITY_STATUS_NOT_FULL, $status);
    }

    /**
     * 流通区为空，但是密集区现在要释放
     * 在补货场景下，不会被释放
     */
    public function testTryReleseStackWithWithEmptyRackWhenTransfer()
    {
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);
        $containerStack->tryRelease(WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER);
        $containerRack->refresh();
        $containerStack->refresh();
        $this->assertNull($containerStack->commodity_id);
        $this->assertEquals($containerRack->commodity_id, 1);
    }

    /**
     * 流通区为空，但是密集区现在要释放
     * 流通区也会释放掉
     */
    public function testTryReleseStackWithWithEmptyRack()
    {
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);
        $containerStack->tryRelease();
        $containerRack->refresh();
        $containerStack->refresh();
        $this->assertNull($containerStack->commodity_id);
        $this->assertNull($containerRack->commodity_id);
    }
    /**
     * 所有储位都是空的，但是有机器人上架的排他锁
     * 储位不会被释放
     */
    public function testTryReleseStackWithAllEmptyButLocked()
    {
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStoragePutawayHoldLog::class)->create([
            'warehouse_id' => $containerRack->warehouse_id,
            'container_id' => $containerRack->container_id,
            'storage_area' => $containerRack->storage_area
        ]);
        $containerRack->tryRelease();
        $this->assertNotNull($containerRack->refresh()->commodity_id);
    }
}

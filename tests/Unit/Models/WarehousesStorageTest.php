<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\FeatureTestCase;
use Tests\TestCase;
use Mockery\MockInterface;
use Illuminate\Foundation\Testing\WithFaker;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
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
     * 流通区为空，但是密集区现在要释放
     * 在补货场景下，不会被释放
     */
    public function testTryReleseStackWithWithEmptyRackWhenTransfer()
    {
        $containerRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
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
        $containerRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $containerStack->tryRelease();
        $containerRack->refresh();
        $containerStack->refresh();
        $this->assertNull($containerStack->commodity_id);
        $this->assertNull($containerRack->commodity_id);
    }
}

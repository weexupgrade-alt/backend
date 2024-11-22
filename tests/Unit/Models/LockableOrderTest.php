<?php

namespace Tests\Unit\Models;

use App\OutboundOrderPickingBatch;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\InventoryLog;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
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
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\FeatureTestCase;
use Tests\TestCase;
use Mockery\MockInterface;
use Illuminate\Foundation\Testing\WithFaker;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use SebastianBergmann\RecursionContext\InvalidArgumentException;
use PHPUnit\Framework\ExpectationFailedException;

/**
 * LockableOrder 的测试用例
 * 后续可将 锁库存相关的测试用例迁移至此
 */
class LockableOrderTest extends FeatureTestCase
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
     * 测试流通区库存不足时，应当从密集区出库
     * https://github.com/zipto/backend-app/issues/2826
     */
    public function testBacklogByStackWhileRackNotSuffiency()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 构造1个流通区储位，但是已经没有库存
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => null,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 0,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $containerRack->take_batch_id = $batch->id;
        $containerRack->take_batch_time = $batch->put_on_at;
        $containerRack->save();

        // 构造1个流通区储位，但是已经没有库存
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'type' => null,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $box->id,
        ]);
        $containerStack->take_batch_id = $batch->id;
        $containerStack->take_batch_time = $batch->put_on_at;
        $containerStack->save();

        // 发货区域为流通区
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
            'stock_sufficiency' => true,
        ]);

        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $order->tryLockItems();
        $this->assertEquals(OrderItem::SKU_SUFFINCIENCY, $item->refresh()->lock_status);
        $this->assertEquals(Warehouse::AREA_STACK, $order->refresh()->sort_area);
        $this->assertTrue(WarehouseStorageCommodityBacklog::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'source_id' => $order->id,
            'container_id' => $containerStack->container_id,
            'count' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouses_storages_id' => $containerStack->id,
        ])
        ->exists());
    }
}

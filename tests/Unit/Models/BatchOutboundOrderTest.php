<?php

namespace Tests\Unit\Models;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryItem;
use App\OutboundOrderPickingBatch;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Mockery\MockInterface;
use Tests\TestCase;

class BatchOutboundOrderTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->seed(TestingSeeder::class);
    }

    public function testCountOrderItemsHasPacSsCountNotZero()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $data = $batchOutboundOrder->refresh()->countOrderItems();
        $this->assertEquals(1, $data['pac_ss_count']);
    }

    public function testMakeCachedOrderItemsCountAppendPacSsCount()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $batchOutboundOrder->refresh()->makeCachedOrderItemsCount(true);
        $this->assertEquals(1, $batchOutboundOrder->pac_ss_count);
    }

    public function testMakeCachedOrderItemsCountNotAppendPacSsCount()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'batchable_type' => \App\BulkOutboundOrder::class
        ]);
        factory(BulkOutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $batchOutboundOrder->refresh()->makeCachedOrderItemsCount(true);
        $this->assertEquals(null, $batchOutboundOrder->pac_ss_count);
    }

    public function testCountOrderItemsPacSsCountIsZero()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_EXP'
        ]);
        $data = $batchOutboundOrder->refresh()->countOrderItems();
        $this->assertEquals(0, $data['pac_ss_count']);
    }

    /**
     * 创建大宗批次分拣机器人作业
     */
    public function testCreateOrderJobSuccess()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => 1,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'batchable_type' => BulkOutboundOrder::class,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT
        ]);
        $bulkCommodity = factory(Commodity::class)->create();
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => $batchOutboundOrder->warehouse_id,
            'stock_sufficiency' => true,
            'batch_id' => $batchOutboundOrder->id
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_SORTING);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        $item = factory(OutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'delivery_id' => $delivery->id,
        ]);
        // 储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $stackBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        $stackItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'container_id' => $storage->container_id,
            'mounted_count' => 1,
        ]);
        $storage->take_batch_id = $stackItem->id;
        $storage->take_batch_time = $stackItem->put_on_at;
        $storage->save();
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $bulkOutbound->warehouse_id,
            'storage_area' => $storage->storage_area,
        ]);
        // 下架方案
        WarehouseStorageCommodityBacklog::generate(
            $bulkCommodity->id,
            $bulkOutbound->warehouse_id,
            $item->count,
            $bulkOutbound->id,
            WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER
        );
        Queue::fake();
        $batchOutboundOrder->createRobotOrderJob(1, false);
        $orderJob = $batchOutboundOrder->robotOrderJobs()->first();
        $this->assertEquals(RobotOrderJob::STATE_SENDING, $orderJob->state);
        $this->assertEquals(1, $orderJob->tasks->count());
    }
}

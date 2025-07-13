<?php

namespace Tests\Unit\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\Jobs\Tiktok\BulkOrderConfirmStatus;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOrderConfirmStatusTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $userId;
    private $commodity;
    private $userConfig;
    private $shopInfo;
    private $tkWarehouseId;
    private $warehouse;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $this->userConfig = factory(TkPullOrderUserConfig::class)->create();
        $this->shopInfo = $this->userConfig->thirdPartyShopInfo;
        $this->userId = $this->userConfig->user_id;
        $this->tkWarehouseId = $this->faker->randomNumber(9, true);
        $this->warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
    }

    /**
     * @group Tiktok
     * 测试推送带面单出库单确认队列
     */
    public function testTiktokBulkOutboundOrderConfirmSuccess()
    {
        Queue::fake();
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => $this->warehouse->id,
            'label_image_url' => $this->faker->url,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $bulkOrder->id,
            'orderable_type' => BulkOutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'total_mounted_count' => 10,
        ]);
        // 增加库存
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouse->id,
            'release_at' => null,
            'maxcount' => 1000,
            'is_transport' => false,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => WarehouseStorage::TYPE_BOX,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 10,
            'user_id' => $this->userId,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $this->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => $this->userId, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $bulkOrder->id,
        ]);
        $job = new BulkOrderConfirmStatus($this->shopInfo, collect([$tkOrder]), $bulkOrder);
        $job->handle();
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $bulkOrder->refresh()->currentState());
    }
    /**
     * @group Tiktok
     * 测试推送带面单出库单确认队列 - 库存不足
     */
    public function testTiktokBulkOutboundOrderConfirmFail()
    {
        Queue::fake();
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => $this->warehouse->id,
            'label_image_url' => $this->faker->url,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $bulkOrder->id,
            'orderable_type' => BulkOutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'total_mounted_count' => 10,
        ]);
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => $this->userId, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $bulkOrder->id,
        ]);
        $job = new BulkOrderConfirmStatus($this->shopInfo, collect([$tkOrder]), $bulkOrder);
        $job->handle();
        $this->assertTrue($bulkOrder->refresh()->trashed()); // 订单异常被删除
        $this->assertEquals(0, $tkOrder->refresh()->bulkOutboundOrders()->count()); // TK解除关联
    }
}

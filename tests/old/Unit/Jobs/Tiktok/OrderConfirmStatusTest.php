<?php

namespace Tests\old\Unit\Jobs\Tiktok;

use App\Commodity;
use App\CommodityWarehouse;
use App\Jobs\Tiktok\OrderConfirmStatus;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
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
use Tests\old\FeatureTestCase;

class OrderConfirmStatusTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $userId;
    private $commodity;
    private $userConfig;
    private $shopInfo;
    private $tkWarehouseId;
    private $warehouse;
    private $mock;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $this->userConfig = factory(TkPullOrderUserConfig::class)->create();
        $this->shopInfo = $this->userConfig->thirdPartyShopInfo;
        $this->userId = $this->userConfig->user_id;
        $this->tkWarehouseId = $this->faker->randomNumber(9, true);
        $this->warehouse = Warehouse::find(1);
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
    }

    /**
     * @group Tiktok
     * 测试推送一件代发出库单确认队列
     */
    public function testTiktokOutboundOrderConfirmSuccess()
    {
        Queue::fake();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'warehouse_id' => $this->warehouse->id,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        // 绑定可用渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $this->warehouse->id, 'channel_key' => 'PAC_SS']);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
            'length' => 10,
            'width'  => 10,
            'height' => 10,
            'weight' => 10
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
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
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => $this->userId, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        $job = new OrderConfirmStatus($this->shopInfo, collect([$tkOrder]), $order);
        $job->handle();
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->refresh()->currentState());
    }
    /**
     * @group Tiktok
     * 测试推送一件代发出库单确认队列 - 库存不足
     */
    public function testTiktokOutboundOrderConfirmFail()
    {
        Queue::fake();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'warehouse_id' => $this->warehouse->id,
            'shipping_channel_key' => 'PAC_SS',
        ]);
        // 绑定可用渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => $this->warehouse->id, 'channel_key' => 'PAC_SS']);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
            'length' => 10,
            'width'  => 10,
            'height' => 10,
            'weight' => 10
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'total_mounted_count' => 10,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => $this->userId, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        $job = new OrderConfirmStatus($this->shopInfo, collect([$tkOrder]), $order);
        $job->handle();
        $this->assertTrue($order->refresh()->trashed()); // 订单异常被删除
        $this->assertEquals(0, $tkOrder->refresh()->outboundOrders()->count()); // TK解除关联
    }
}

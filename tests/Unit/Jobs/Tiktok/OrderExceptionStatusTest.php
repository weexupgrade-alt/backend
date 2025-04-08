<?php

namespace Tests\Unit\Jobs\Tiktok;

use App\Commodity;
use App\CommodityWarehouse;
use App\Jobs\Tiktok\OrderExceptionStatus;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Tests\Traits\TiktokUtil;

class OrderExceptionStatusTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;
    use TiktokUtil;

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
        $this->warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
    }

    /**
     * @group Tiktok
     * 测试推送一件代发出库单异常处理
     */
    public function testTiktokOutboundOrderExceptionSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'split_or_combine_tag' => '',
                ])
            ]]]), 200)
        ]) ;
        $job = new OrderExceptionStatus($order, OutboundOrder::STATE_CONFIRMING, OutboundOrder::STATE_DRAFT);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_EXCEPTION, $tkOrder->refresh()->state);
        $this->assertTrue($order->refresh()->trashed());
        $this->assertTrue($map->refresh()->trashed());
    }
    /**
     * @group Tiktok
     * 测试推送一件代发出库单异常处理 - 合单
     */
    public function testTiktokCombinedOutboundOrderExceptionSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        // 获取订单详情时的 Mock 数据
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => ['next_page_token' => '','orders' => [
                $this->generateOrder([
                    'id' => $tkOrder->tk_order_id,
                    'warehouse_id' => $this->tkWarehouseId ,
                    'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
                    'split_or_combine_tag' => 'combined',
                ])
            ]]]), 200)
        ]) ;
        $job = new OrderExceptionStatus($order, OutboundOrder::STATE_CONFIRMING, OutboundOrder::STATE_DRAFT);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_EXCEPTION, $tkOrder->refresh()->state);
        $this->assertTrue($order->refresh()->trashed());
        $this->assertTrue($map->refresh()->trashed());
    }
}

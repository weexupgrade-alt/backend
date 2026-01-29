<?php

namespace Tests\old\Unit\Jobs\Tiktok;

use App\Jobs\Tiktok\OrderShippingInfoPush;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\OutboundOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\TiktokUtil;

class OrderShippingInfoPushTest extends FeatureTestCase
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
     * 测试一件代发推送订单信息 - 成功
     */
    public function testOrderWaitForSortShippingInfoPushSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG,
            'state' => TkOriginalOrder::STATE_DISTRIBUTED
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
            'state'                => null
        ]);
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => []]), 200)
        ]);
        $job = new OrderShippingInfoPush($order, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $job->handle();
        $this->assertEquals(TkOrderOutboundOrderMap::MARK_AS_SHIPPED, $map->refresh()->state);
    }

    /**
     * @group Tiktok
     * 测试一件代发推送订单信息 - 失败
     */
    public function testOrderWaitForSortShippingInfoPushFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'state' => TkOriginalOrder::STATE_DISTRIBUTED
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::COMBINE_TAG,
            'state' => TkOriginalOrder::STATE_DISTRIBUTED
        ]);
        $map = factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
            'state'                => null
        ]);
        Http::fake([
            '*' => Http::response(json_encode(['code' => 500,'message' => 'Error', 'data' => []]), 200)
        ]);
        $job = new OrderShippingInfoPush($order, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $job->handle();
        $this->assertEquals(TkOrderOutboundOrderMap::MARK_AS_SHIPPED_FAILED, $map->refresh()->state);
    }
}

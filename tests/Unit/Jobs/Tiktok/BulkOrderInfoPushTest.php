<?php

namespace Tests\Unit\Jobs\Tiktok;

use App\BulkOutboundOrder;
use App\Jobs\Tiktok\BulkOrderInfoPush;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\OutboundOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;
use Tests\Traits\TiktokUtil;

class BulkOrderInfoPushTest extends FeatureTestCase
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
        $this->warehouse = Warehouse::first();
        $this->shopInfo->tk_warehouse_map = [$this->tkWarehouseId => $this->warehouse->code];
        $this->shopInfo->save();
    }

    /**
     * @group Tiktok
     * 测试三方面单推送订单信息 - 成功
     */
    public function testFinishedBulkOrderInfoPushSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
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
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'msg' => 'Success', 'data' => []]), 200)
        ]);
        $job = new BulkOrderInfoPush($order, BulkOutboundOrder::STATE_UNCHARGED, BulkOutboundOrder::STATE_FINISHED);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::FEEDBACK_SUCCESS, $tkOrder->refresh()->state);
    }
}

<?php

namespace Tests\old\Unit\Jobs\Tiktok;

use App\Jobs\Tiktok\OrderRequestCancel;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\OrderAddress;
use App\OutboundOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\old\FeatureTestCase;

class OrderRequestCancelTest extends FeatureTestCase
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
     * 测试推送一件代发请求取消
     */
    public function testTiktokOrderRequestCancelSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create(['user_id' => $this->userId, 'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        Http::fake([
            '*' => Http::response(json_encode(['code' => 0,'message' => 'Success', 'data' => [
                'cancel_id' =>  $this->faker->randomNumber(9),
                "cancel_status" => "CANCELLATION_REQUEST_SUCCESS"
            ]]), 200)
        ]);
        $job = new OrderRequestCancel($order);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::STATE_ADMIN_DELETE, $tkOrder->refresh()->state);
    }
}

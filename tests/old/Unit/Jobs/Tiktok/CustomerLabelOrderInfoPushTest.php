<?php

namespace Tests\old\Unit\Jobs\Tiktok;

use App\Jobs\Tiktok\CustomerLabelOrderInfoPush;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Models\Tiktok\TkRequestErrorLog;
use App\OutboundOrder;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Exception;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\TiktokUtil;

class CustomerLabelOrderInfoPushTest extends FeatureTestCase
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
     * 测试三方面单推送订单信息 - 成功
     */
    public function testFinishedBulkOrderInfoPushSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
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
        $job = new CustomerLabelOrderInfoPush($order, OutboundOrder::STATE_UNCHARGED, OutboundOrder::STATE_FINISHED);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::FEEDBACK_SUCCESS, $tkOrder->refresh()->state);
    }

    /**
     * @group Tiktok
     * 测试推送信息 - 失败
     */
    public function testTiktokOrderInfoPushConnectFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG
        ]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        Http::fake(['*' => function ($request) {
            throw new ConnectionException('connection error');
        }]);

        $job = new CustomerLabelOrderInfoPush($order, OutboundOrder::STATE_UNCHARGED, OutboundOrder::STATE_FINISHED);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::FEEDBACK_FAILED, $tkOrder->refresh()->state);
        $this->assertStringContainsString('connection error', json_encode(TkRequestErrorLog::first()->response));
    }

    /**
     * @group Tiktok
     * 测试推送信息 - 失败
     */
    public function testTiktokOrderInfoPushRequestFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG
        ]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        Http::fake(['*' => function ($request) {
            throw new RequestException(new Response(new Psr7Response(403)));
        }]);

        $job = new CustomerLabelOrderInfoPush($order, OutboundOrder::STATE_UNCHARGED, OutboundOrder::STATE_FINISHED);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::FEEDBACK_FAILED, $tkOrder->refresh()->state);
        $this->assertStringContainsString('403', json_encode(TkRequestErrorLog::first()->response));
    }

    /**
     * @group Tiktok
     * 测试推送信息 - 失败
     */
    public function testTiktokOrderInfoPushFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG
        ]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        Http::fake(['*' => function ($request) {
            throw new Exception('fatal error');
        }]);
        $job = new CustomerLabelOrderInfoPush($order, OutboundOrder::STATE_UNCHARGED, OutboundOrder::STATE_FINISHED);
        $job->handle();
        $this->assertEquals(TkOriginalOrder::FEEDBACK_FAILED, $tkOrder->refresh()->state);
        $this->assertStringContainsString('fatal error', json_encode(TkRequestErrorLog::first()->response));
    }
}

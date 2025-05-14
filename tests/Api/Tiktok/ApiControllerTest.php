<?php

namespace Tests\Api\Tiktok;

use App\BulkOutboundOrder;
use App\Jobs\Tiktok\BulkOrderCancelStatus;
use App\Jobs\Tiktok\OrderCancelStatus;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class ApiControllerTest extends FeatureTestCase
{
    use WithFaker;
    use DatabaseTransactions;

    private $userId;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->userId = 80000;
    }

    /**
     * @group Tiktok
     * 测试一件代发取消成功
     */
    public function testOrderCancelSuccess()
    {
        Queue::fake();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_SELLER,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG,
            'state' => TkOriginalOrder::STATE_DISTRIBUTED,
        ]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        $shopInfo = $tkOrder->thirdPartyShopInfo;
        $json = [
            "type" => 11,
            "tts_notification_id" => $this->faker->randomNumber(9),
            "shop_id" => $shopInfo->shop_id,
            "timestamp" => now(),
            "data" => [
                "order_id" => $tkOrder->tk_order_id,
                "cancellations_role" => "BUYER",
                "cancel_status" => "CANCELLATION_REQUEST_COMPLETE",
                "cancel_id" => $this->faker->randomNumber(9),
                "create_time" => now(),
            ],
        ];

        $this->postJson(route('tiktok.api.webhook'), $json)
            ->assertStatus(200);

        Queue::assertPushedOn('tiktok:order-cancel-status', OrderCancelStatus::class);
    }

    /**
     * @group Tiktok
     * 测试三方面单取消成功
     */
    public function testBulkOrderCancelSuccess()
    {
        Queue::fake();
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->userId,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 关联 TK 单
        $tkOrder = factory(TkOriginalOrder::class)->create([
            'user_id' => $this->userId,
            'shipping_type' => TkOriginalOrder::SHIPPING_TYPE_TIKTOK,
            'split_or_combine_tag' => TkOriginalOrder::NORMAL_TAG,
            'state' => TkOriginalOrder::STATE_DISTRIBUTED,
        ]);
        factory(TkOrderOutboundOrderMap::class)->create([
            'user_id'              => $this->userId,
            'tk_original_order_id' => $tkOrder->id,
            'tk_order_id'          => $tkOrder->tk_order_id,
            'outbound_order_id'    => $order->id,
        ]);
        $shopInfo = $tkOrder->thirdPartyShopInfo;
        $json = [
            "type" => 11,
            "tts_notification_id" => $this->faker->randomNumber(9),
            "shop_id" => $shopInfo->shop_id,
            "timestamp" => now(),
            "data" => [
                "order_id" => $tkOrder->tk_order_id,
                "cancellations_role" => "BUYER",
                "cancel_status" => "CANCELLATION_REQUEST_COMPLETE",
                "cancel_id" => $this->faker->randomNumber(9),
                "create_time" => now(),
            ],
        ];

        $this->postJson(route('tiktok.api.webhook'), $json)
            ->assertStatus(200);

        Queue::assertPushedOn('tiktok:bulk-order-cancel-status', BulkOrderCancelStatus::class);
    }
}

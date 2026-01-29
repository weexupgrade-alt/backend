<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class OrderShippingInfoPushTest extends FeatureTestCase
{
    use WithFaker;
    use RefreshDatabase;

    private $user;
    private $commodity;
    private $temuMap;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel();
        $this->seed(TestingSeeder::class);
        $temuMap = factory(TemuSkuMap::class)->create();
        $temuMap->cw_access_token = TemuTools::makeToken($temuMap->user_id);
        $temuMap->save();
        $this->temuMap = $temuMap;
        $user = User::find($temuMap->user_id);
        $user->email_verify = true;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $sku = array_get($temuMap->skus, 0);
        $this->commodity = Commodity::where('SKU', $sku)->first();
    }

    /**
     * @group Temu
     * 测试小包出库单确认触发订单状态推送 - 成功
     */
    public function testOrderWaitForSortShippingInfoPushSuccess()
    {
        Queue::fake();
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $outboundOrder->state = OutboundOrder::STATE_ACCOUNTING_INVENTORY;
        $outboundOrder->save();
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $outboundOrder->runEvent('accounting_inventory');
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $outboundOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:order-shipping-info-push', OrderShippingInfoPush::class);
    }
    /**
     * @group Temu
     * 测试小包出库单信息推送 - 成功
     */
    public function testOrderShippingInfoPushSuccess()
    {
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);

        // 去除 测试渠道 数组中的 UPS_GRD
        $shippingChannel = array_keys(config('temu.carrier_map'));
        $shippingChannel = array_values(array_diff($shippingChannel, ['UPS_GRD']));
        $shippingChannel = $this->faker->randomElement($shippingChannel);

        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id, 'shipping_channel_key' => $shippingChannel]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $instance = new FakeOrderShippingInfoPush(
            $outboundOrder,
            OutboundOrder::STATE_ACCOUNTING_INVENTORY,
            OutboundOrder::STATE_WAITING_FOR_SORT
        );
        $instance->setTestFunc(function ($request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.order-shipping-info-push'), $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('batchOrderNo', $request);
            $this->assertArrayHasKey('carrierName', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('orderSnList', $request);
            $this->assertArrayHasKey('shippingTime', $request);
            $this->assertArrayHasKey('trackingNumber', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
        });
        $instance->handle();
    }
}
// @codingStandardsIgnoreStart
class FakeOrderShippingInfoPush extends OrderShippingInfoPush
{
    private $testFunc;
    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
    {
        if(is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType);
        }
    }
    public function setTestFunc($func)
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd

<?php

namespace Tests\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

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
    public function testOrderSortedInfoPushSuccess()
    {
        Queue::fake();
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $batchOrder = $batchOrderList->batchOrder;
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $outboundOrder->state = OutboundOrder::STATE_SORTING;
        $outboundOrder->save();
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $batchOrderList->save();
        $batchOrder->state = TemuQueryBatchOrder::STATE_MULTI_CASTED;
        $batchOrder->save();
        $outboundOrder->runEvent('finish_sort');
        $this->assertEquals(OutboundOrder::STATE_SORTED, $outboundOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:order-shipping-info-push', OrderShippingInfoPush::class);
    }
    /**
     * @group Temu
     * 测试小包出库单信息推送 - 成功
     */
    public function testOrderShippingInfoPushSuccess()
    {
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $instance = new FakeOrderShippingInfoPush(
            $outboundOrder,
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED
        );
        $instance->setTestFunc(function ($uri, $request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.order-shipping-info-push'), $uri);
            $this->assertEquals('order_shipping_info_push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('batchOrderNo', $request);
            $this->assertArrayHasKey('carrierName', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('cwWarehouseCode', $request);
            $this->assertArrayHasKey('cwWarehouseName', $request);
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
    public function sendRequest(string $uri, array $request, array $logAppend, string $pushType):?array
    {
        if(is_callable($this->testFunc)){
            return call_user_func($this->testFunc, $uri, $request, $logAppend, $pushType);
        }
    }
    public function setTestFunc($func){
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd

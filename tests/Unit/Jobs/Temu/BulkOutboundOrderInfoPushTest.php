<?php

namespace Tests\Unit\Jobs\Temu;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\Temu\BulkOutboundOrderInfoPush;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOutboundOrderInfoPushTest extends FeatureTestCase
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
     * 测试三方面单出库单确认触发订单状态推送 - 成功
     */
    public function testOrderWaitForSortShippingInfoPushSuccess()
    {
        Queue::fake();
        $batchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL]);
        $outboundOrder->state = BulkOutboundOrder::STATE_UNCHARGED;
        $outboundOrder->save();
        // 关联 OutboundOrder 和 TemuQueryBulkBatchOrderList
        $batchOrderList->bulk_outbound_order_id = $outboundOrder->id;
        $batchOrderList->state = TemuQueryBulkBatchOrderList::STATE_SORTED;
        $batchOrderList->save();
        $batchOrder = $batchOrderList->bulkBatchOrder;
        $batchOrder->state = TemuQueryBulkBatchOrder::STATE_SORTED;
        $batchOrder->save();
        $outboundOrder->runEvent('deduce_success');
        $this->assertEquals(BulkOutboundOrder::STATE_FINISHED, $outboundOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:bulk-outbound-order-info-push', BulkOutboundOrderInfoPush::class);
    }
    /**
     * @group Temu
     * 测试小包出库单信息推送 - 成功
     */
    public function testOrderShippingInfoPushSuccess()
    {
        $batchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $shippingChannel = $this->faker->randomElement(array_keys(config('temu.carrier_map')));
        $outboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => $this->user->id, 'shipping_channel_key' => $shippingChannel, 'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->bulk_outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $instance = new FakeBulkOutboundOrderInfoPush(
            $outboundOrder,
            BulkOutboundOrder::STATE_SORTED,
            BulkOutboundOrder::STATE_FINISHED
        );
        $instance->setTestFunc(function ($request, $logAppend, $pushType) {
            $this->assertEquals('bulk.' . config('temu.common_uri.outbound-order-info-push'), $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('statusChangeTime', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('trackingNumber', $request);
            $this->assertArrayHasKey('carrierName', $request);
            $this->assertArrayHasKey('wmsOrderSn', $request);
            $this->assertArrayHasKey('cwWarehouseCode', $request);
            $this->assertArrayHasKey('cwWarehouseName', $request);
            $this->assertArrayHasKey('cwWarehouseRegion', $request);
            $this->assertArrayHasKey('cwWarehouseCity', $request);
            $this->assertArrayHasKey('cwWarehouseAddress', $request);
            $this->assertArrayHasKey('receiveTime', $request);
            $this->assertArrayHasKey('shippingTime', $request);
            $this->assertArrayHasKey('tailShippingMode', $request);
            $this->assertArrayHasKey('logisticsProduct', $request);
            $this->assertArrayHasKey('packageLength', $request);
            $this->assertArrayHasKey('packageWidth', $request);
            $this->assertArrayHasKey('packageHeight', $request);
            $this->assertArrayHasKey('packageWeight', $request);
            $this->assertArrayHasKey('skuInfoList', $request);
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
class FakeBulkOutboundOrderInfoPush extends BulkOutboundOrderInfoPush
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

<?php

namespace Tests\Unit\Jobs\Temu;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Jobs\Temu\BulkOrderShippingInfoPush;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

class BulkOrderShippingInfoPushTest extends FeatureTestCase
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
     * 测试大宗出库单确认触发订单状态推送 - 成功
     */
    public function testBulkOrderWaitForSortShippingInfoPushSuccess()
    {
        Queue::fake();
        $bulkBatchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(BulkOutboundOrder::class)->create(['user_id' => $this->user->id]);
        $bulkOrder->state = BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY;
        $bulkOrder->save();
        // 关联 BulkOutboundOrder 和 TemuQueryBulkBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $bulkOrder->runEvent('accounting_inventory');
        $this->assertEquals(BulkOutboundOrder::STATE_WAITING_FOR_SORT, $bulkOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:bulk-order-shipping-info-push', BulkOrderShippingInfoPush::class);
    }
    /**
     * @group Temu
     * 测试大宗出库单信息推送 - 成功
     */
    public function testBulkOrderShippingInfoPushSuccess()
    {
        $bulkBatchOrderList = factory(TemuQueryBulkBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(BulkOutboundOrder::class)->create(['user_id' => $this->user->id]);
        // 关联 BulkOutboundOrder 和 TemuQueryBulkBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $instance = new FakeBulkOrderShippingInfoPush(
            $bulkOrder,
            BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY,
            BulkOutboundOrder::STATE_WAITING_FOR_SORT
        );
        $instance->setTestFunc(function ($uri, $request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.order-shipping-info-push'), $uri);
            $this->assertEquals('bulk_order_shipping_info_push', $pushType);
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
class FakeBulkOrderShippingInfoPush extends BulkOrderShippingInfoPush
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

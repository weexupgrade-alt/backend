<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\CustomerLabelOrderStatusChange;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class CustomerLabelOrderStatusChangeTest extends FeatureTestCase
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
     * 测试大宗出库单等待发货触发订单状态推送 - 成功
     */
    public function testBulkOrderWaitForShipPushSuccess()
    {
        Queue::fake();
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED;
        $bulkBatchOrderList->save();
        $bulkBatchOrder = $bulkBatchOrderList->bulkBatchOrder;
        $bulkBatchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $bulkBatchOrder->save();
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkOrder->state = OutboundOrder::STATE_SORTING;
        $bulkOrder->save();
        // 关联 BulkOutboundOrder 和 TemuQueryCustomerLabelBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $bulkOrder->runEvent('finish_sort');
        $this->assertEquals(OutboundOrder::STATE_SORTED, $bulkOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:bulk-order-status-change', CustomerLabelOrderStatusChange::class);
    }
    /**
     * @group Temu
     * 测试大宗出库单发货触发订单状态推送 - 成功
     */
    public function testBulkOrderFinishPushSuccess()
    {
        Queue::fake();
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_SORTED;
        $bulkBatchOrderList->save();
        $bulkBatchOrder = $bulkBatchOrderList->bulkBatchOrder;
        $bulkBatchOrder->state = TemuQueryBatchOrder::STATE_SORTED;
        $bulkBatchOrder->save();
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkOrder->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
        $bulkOrder->save();
        // 关联 BulkOutboundOrder 和 TemuQueryCustomerLabelBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $bulkOrder->runEvent('deduce_success');
        $this->assertEquals(OutboundOrder::STATE_FINISHED, $bulkOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:bulk-order-status-change', CustomerLabelOrderStatusChange::class);
    }
    /**
     * @group Temu
     * 测试大宗出库单信息推送 - 成功
     */
    public function testBulkOrderShipBulkOrderStatusChangeSuccess()
    {
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        // 关联 BulkOutboundOrder 和 TemuQueryCustomerLabelBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $instance = new FakeCustomerLabelOrderStatusChange(
            $bulkOrder,
            OutboundOrder::STATE_WAITING_FOR_SHIP,
            OutboundOrder::STATE_FINISHED
        );
        $instance->setTestFunc(function ($request, $logAppend, $pushType) {
            $this->assertEquals('bulk.' . config('temu.common_uri.order-status-change'), $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('batchOrderNo', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('orderSnList', $request);
            $this->assertArrayHasKey('orderStatus', $request);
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
class FakeCustomerLabelOrderStatusChange extends CustomerLabelOrderStatusChange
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

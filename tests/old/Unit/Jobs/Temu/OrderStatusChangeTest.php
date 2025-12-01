<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Jobs\Temu\OrderStatusChange;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OrderAddress;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class OrderStatusChangeTest extends FeatureTestCase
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
     * 测试大宗出库单分拣完成触发订单状态推送 - 成功
     */
    public function testOrderWaitForShipPushSuccess()
    {
        Queue::fake();
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $batchOrderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $batchOrderList->save();
        $batchOrder = $batchOrderList->BatchOrder;
        $batchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $batchOrder->save();
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $outboundOrder->state = OutboundOrder::STATE_SORTING;
        $outboundOrder->save();
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $outboundOrder->runEvent('finish_sort');
        $this->assertEquals(OutboundOrder::STATE_SORTED, $outboundOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:order-status-change', OrderStatusChange::class);
    }
    /**
     * @group Temu
     * 测试大宗出库单发货触发订单状态推送 - 成功
     */
    public function testOrderFinishPushSuccess()
    {
        Queue::fake();
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $batchOrderList->state = TemuQueryBatchOrderList::STATE_SORTED;
        $batchOrderList->save();
        $batchOrder = $batchOrderList->BatchOrder;
        $batchOrder->state = TemuQueryBatchOrder::STATE_SORTED;
        $batchOrder->save();
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $outboundOrder->state = OutboundOrder::STATE_SORTED;
        $outboundOrder->save();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $outboundOrder->runEvent('deduce_success');
        $this->assertEquals(OutboundOrder::STATE_FINISHED, $outboundOrder->refresh()->currentState());
        Queue::assertPushedOn('temu:order-status-change', OrderStatusChange::class);
    }
    /**
     * @group Temu
     * 测试大宗出库单信息推送 - 成功
     */
    public function testOrderShipOrderStatusChangeSuccess()
    {
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $instance = new FakeOrderStatusChange(
            $outboundOrder,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_FINISHED
        );
        $instance->setTestFunc(function ($request, $logAppend, $pushType) {
            $this->assertEquals(config('temu.common_uri.order-status-change'), $pushType);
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
class FakeOrderStatusChange extends OrderStatusChange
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

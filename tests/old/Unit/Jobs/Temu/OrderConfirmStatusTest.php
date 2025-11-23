<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Temu\OrderConfirmStatus;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class OrderConfirmStatusTest extends FeatureTestCase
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
     * 测试推送出库单确认队列
     */
    public function testTemuQueryBatchOrderListConfirmOutboundOrder()
    {
        Queue::fake();
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->save();
        $orderList->confirmOutboundOrder();
        Queue::assertPushedOn('temu:order-confirm-status', OrderConfirmStatus::class);
    }

    /**
     * @group Temu
     * 测试推送出库单确认队列
     */
    public function testTemuQueryBatchOrderListConfirmOutboundOrderFail()
    {
        Queue::fake();
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $this->expectExceptionMessage('一件代发订单不存在');
        $orderList->confirmOutboundOrder();
        Queue::assertNothingPushed('temu:order-confirm-status');
    }

    /**
     * @group Temu
     * 测试小包出库单确认失败信息推送 - 成功
     */
    public function testOrderConfirmStatusErrorPushSuccess()
    {
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id'   => $outboundOrder['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id'   => $commodity['id'],
            'count'          => 1,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id'   => $outboundOrder['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id'   => $commodity2['id'],
            'count'          => 1,
        ]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $instance = new FakeOrderConfirmStatus(
            $batchOrderList
        );
        // 小包出库单确认失败
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($outboundOrder, $batchOrderList, $commodity, $commodity2) {
            // 推送失败关联数据删除
            $this->assertNotNull($outboundOrder->refresh()->deleted_at);
            $this->assertNotNull($batchOrderList->refresh()->deleted_at);
            // 系统标记删除原因
            $this->assertNotNull($batchOrderList->refresh()->delete_reason);

            $this->assertEquals('confirm.fail.outbound.order.status.change.push', $pushType);
            // 校验推送包含信息
            $this->assertArrayHasKey('batchOrderNo', $request);
            $this->assertArrayHasKey('cwProviderCode', $request);
            $this->assertArrayHasKey('cwProviderName', $request);
            $this->assertArrayHasKey('orderSnList', $request);
            $this->assertArrayHasKey('failCode', $request);
            $this->assertArrayHasKey('failReason', $request);
            // 公共参数
            $this->assertArrayHasKey('type', $request);
            $this->assertArrayHasKey('client_id', $request);
            $this->assertArrayHasKey('target_client_id', $request);
            $this->assertArrayHasKey('timestamp', $request);
            $this->assertArrayHasKey('data_type', $request);
            $this->assertArrayHasKey('sign', $request);
            // 报错原因 SKU 库存不足
            $this->assertStringContainsString($commodity->SKU, $request['failReason']);
            $this->assertStringContainsString($commodity2->SKU, $request['failReason']);
        });
        $instance->handle();
    }


    /**
     * @desc  测试小包出库单确认失败信息推送 - 订单已被删除
     * @group Temu
     * @return void
     * @throws LogicException
     */
    public function testOrderConfirmStatusWhenBatchOrderListAlreadyDeleted()
    {
        // 创建关联数据
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);

        // 绑定关联并设置初始状态
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $batchOrderList->save();

        // 预断言：初始状态
        $this->assertNull($batchOrderList->delete_reason);
        $this->assertNull($batchOrderList->deleted_at);
        $this->assertEquals(TemuQueryBatchOrderList::STATE_ACCEPTED, $batchOrderList->state);

        // 软删除 TemuQueryBatchOrderList（目标场景：列表已被删除）
        $batchOrderList->delete();
        $this->assertNotNull($batchOrderList->fresh()->deleted_at);

        // 使用 Fake，若有推送则失败
        $instance = new FakeOrderConfirmStatus($batchOrderList);
        $instance->setTestFunc(function () {
            $this->fail('sendRequest should not be called when batch order list is already deleted.');
        });

        // 执行
        $instance->handle();

        // 断言：未发生任何修改（保持已删除状态，且不写入删除原因）
        $this->assertEquals(TemuQueryBatchOrderList::STATE_ACCEPTED, optional($batchOrderList->fresh())->state);
        $this->assertNull(optional($batchOrderList->fresh())->delete_reason);
        $this->assertNotNull(optional($batchOrderList->fresh())->deleted_at);
    }
}

class FakeOrderConfirmStatus extends OrderConfirmStatus
{
    private $testFunc;

    /**
     * 重写sendRequest方法，校验传参
     */
    public function sendRequest(array $request, array $logAppend, string $pushType): ?array
    {
        if (is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType);
        }
        return null;
    }

    public function setTestFunc($func)
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd

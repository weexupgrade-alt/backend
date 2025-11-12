<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Temu\OrderCancelStatus;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;
use Throwable;

class OrderCancelStatusTest extends FeatureTestCase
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
    public function testOutboundOrderCancelConfirmSuccess()
    {
        Queue::fake();
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $outboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $outboundOrder->save();
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->save();
        $outboundOrder->runEvent('cancel_confirm');
        Queue::assertPushedOn('temu:order-cancel-status', OrderCancelStatus::class);
    }

    /**
     * @group Temu
     * 测试推送出库单确认队列 - 失败
     */
    public function testOutboundOrderCancelConfirmFail()
    {
        $orderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        $outboundOrder->state = OutboundOrder::STATE_ACCOUNTING_INVENTORY;
        $outboundOrder->save();
        $orderList->state = TemuQueryBatchOrderList::STATE_ACCEPTED;
        $orderList->outbound_order_id = $outboundOrder->id;
        $orderList->save();
        $this->assertEquals(TemuQueryBatchOrderList::STATE_ACCEPTED, $orderList->refresh()->state);
        // 出库单删除锁
        $lock = Cache::lock($outboundOrder->getDeleteLock());
        $lock->get();
        $job = new OrderCancelStatus($outboundOrder, OutboundOrder::STATE_ACCOUNTING_INVENTORY, OutboundOrder::STATE_DRAFT);
        $job->handle();
        // 删除过程出错，cancelled 退回 accepted 状态
        $this->assertEquals(TemuQueryBatchOrderList::STATE_ACCEPTED, $orderList->refresh()->state);
        $lock->release();
    }

    /**
     * @group Temu
     * 测试小包出库单确认失败信息推送 - 成功
     */
    public function testOrderCancelStatusErrorPushSuccess()
    {
        $batchOrderList = factory(TemuQueryBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $outboundOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id]);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->outbound_order_id = $outboundOrder->id;
        $batchOrderList->save();
        $instance = new FakeOrderCancelStatus($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_DRAFT);
        // 小包出库单确认失败
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($outboundOrder, $batchOrderList) {
            // 推送失败关联数据删除
            $this->assertNotNull($outboundOrder->refresh()->deleted_at);
            $this->assertNotNull($batchOrderList->refresh()->deleted_at);
            $this->assertEquals(TemuQueryBatchOrderList::STATE_CANCELLED, $batchOrderList->refresh()->state);
            // 系统标记删除原因
            $this->assertNotNull($batchOrderList->refresh()->delete_reason);

            $this->assertEquals('outbound.order.rollback.status.change.push', $pushType);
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
        });
        $instance->handle();
    }


    /**
     * @desc 测试出库单取消状态推送 - 当订单已被删除时
     * @return void
     * @throws LogicException
     * @throws Throwable
     */
    public function testOrderCancelStatusWhenOrderAlreadyDeleted()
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

        // 软删除出库单（先被删除的场景）
        $outboundOrder->delete();
        $this->assertNotNull($outboundOrder->fresh()->deleted_at);

        // 使用 Fake，若有推送则失败
        $instance = new FakeOrderCancelStatus($outboundOrder, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_DRAFT);
        $instance->setTestFunc(function () {
            $this->fail('sendRequest should not be called when order is already deleted.');
        });

        // 执行
        $instance->handle();

        // 断言：未发生任何修改
        $this->assertEquals(TemuQueryBatchOrderList::STATE_ACCEPTED, $batchOrderList->fresh()->state);
        $this->assertNull($batchOrderList->fresh()->delete_reason);
        $this->assertNull($batchOrderList->fresh()->deleted_at);
    }
}

// @codingStandardsIgnoreStart
class FakeOrderCancelStatus extends OrderCancelStatus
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

<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Temu\CustomerLabelOrderCancelStatus;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Tests\old\FeatureTestCase;
use Throwable;

// @codingStandardsIgnoreStart
class CustomerLabelOrderCancelStatusTest extends FeatureTestCase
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
     * 测试推送大宗出库单确认队列 - 失败
     */
    public function testBulkOutboundOrderCancelConfirmFail()
    {
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrder = $bulkBatchOrderList->bulkBatchOrder;
        $bulkBatchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $bulkBatchOrder->save();
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id, 'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder->save();
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED;
        $bulkBatchOrderList->save();
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, $bulkBatchOrderList->refresh()->state);
        // 出库单删除锁
        $lock = Cache::lock($bulkOrder->getDeleteLock());
        $lock->get();
        $job = new CustomerLabelOrderCancelStatus($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_WAITING_FOR_SORT);
        $job->handle();
        // 删除过程出错，cancelled 退回 accepted 状态
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, $bulkBatchOrderList->refresh()->state);
        $lock->release();
    }

    /**
     * @group Temu
     * 测试大宗出库单取消信息推送 - 成功
     */
    public function testBulkOrderShipBulkOrderCancelStatusSuccess()
    {
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        // 关联 BulkOutboundOrder 和 TemuQueryCustomerLabelBatchOrderList
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $instance = new FakeCustomerLabelOrderCancelStatus(
            $bulkOrder,
            OutboundOrder::STATE_WAITING_FOR_SORT,
            OutboundOrder::STATE_WAITING_FOR_SORT
        );
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($bulkOrder, $bulkBatchOrderList) {
            // 系统标记删除原因
            $this->assertNotNull($bulkBatchOrderList->refresh()->delete_reason);
            // 推送失败关联数据删除
            $this->assertNotNull($bulkOrder->refresh()->deleted_at);
            $this->assertNotNull($bulkBatchOrderList->refresh()->deleted_at);
            $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_CANCELLED, $bulkBatchOrderList->refresh()->state);
            $this->assertEquals('bulk.outbound.order.rollback.status.change.push', $pushType);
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


    /**
     * @desc  测试大宗出库单取消状态 - 当订单已被删除时
     * @group Temu
     * @return void
     * @throws LogicException
     * @throws Throwable
     */
    public function testBulkOrderCancelStatusWhenOrderAlreadyDeleted()
    {
        // 创建关联数据
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrder = $bulkBatchOrderList->bulkBatchOrder;
        $bulkBatchOrder->state = TemuQueryBatchOrder::STATE_ACCEPTED;
        $bulkBatchOrder->save();

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'    => $this->user->id,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $bulkOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder->save();

        // 绑定关联
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED;
        $bulkBatchOrderList->save();

        // 预断言：初始状态
        $this->assertNull($bulkBatchOrderList->delete_reason);
        $this->assertNull($bulkBatchOrderList->deleted_at);
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, $bulkBatchOrderList->state);

        // 软删除出库单（先被删除的场景）
        $bulkOrder->delete();
        $this->assertNotNull($bulkOrder->fresh()->deleted_at);

        // 使用 Fake，若有推送则失败
        $instance = new FakeCustomerLabelOrderCancelStatus(
            $bulkOrder,
            OutboundOrder::STATE_WAITING_FOR_SORT,
            OutboundOrder::STATE_WAITING_FOR_SORT
        );
        $instance->setTestFunc(function () {
            $this->fail('sendRequest should not be called when order is already deleted.');
        });

        // 执行
        $instance->handle();

        // 断言：未发生任何修改
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, $bulkBatchOrderList->fresh()->state);
        $this->assertNull($bulkBatchOrderList->fresh()->delete_reason);
        $this->assertNull($bulkBatchOrderList->fresh()->deleted_at);
    }
}

class FakeCustomerLabelOrderCancelStatus extends CustomerLabelOrderCancelStatus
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

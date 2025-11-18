<?php

namespace Tests\old\Unit\Jobs\Temu;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\Temu\CustomerLabelOrderConfirmStatus;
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

class CustomerLabelOrderConfirmStatusTest extends FeatureTestCase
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
     * 测试推送带面单出库单确认队列
     */
    public function testTemuQueryBulkBatchOrderListConfirmOutboundOrder()
    {
        Queue::fake();
        $bulkOrder = factory(OutboundOrder::class)->create(['user_id' => $this->user->id,'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkBatchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkBatchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $bulkBatchOrderList->save();
        $bulkBatchOrderList->confirmBulkOutboundOrder();
        Queue::assertPushedOn('temu:bulk-order-confirm-status', CustomerLabelOrderConfirmStatus::class);
    }

    /**
     * @group Temu
     * 测试带面单出库单确认失败信息推送 - 成功
     */
    public function testBulkOrderConfirmStatusErrorPushSuccess()
    {
        $batchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'              => $this->user->id,
            'order_type'           => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkCommodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkOrder->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count'        => 1,
        ]);
        $bulkOrder->items()->create([
            'commodity_id' => $bulkCommodity2->id,
            'count'        => 1,
        ]);
        // 模拟一个确认会抛异常的状态
        // $bulkOrder->changeState(OutboundOrder::STATE_SORTED);
        // 关联 OutboundOrder 和 TemuQueryBatchOrderList
        $batchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $batchOrderList->save();
        $instance = new FakeCustomerLabelOrderConfirmStatus(
            $batchOrderList
        );
        // 出库单确认失败
        $instance->setTestFunc(function ($request, $logAppend, $pushType) use ($bulkOrder, $batchOrderList, $bulkCommodity, $bulkCommodity2) {
            // 推送失败关联数据删除
            $this->assertNotNull($bulkOrder->refresh()->deleted_at);
            $this->assertNotNull($batchOrderList->refresh()->deleted_at);
            // 系统标记删除原因
            $this->assertNotNull($batchOrderList->refresh()->delete_reason);
            $this->assertEquals('bulk.confirm.fail.outbound.order.status.change.push', $pushType);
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
            // 报错原因SKU库存不足
            $this->assertStringContainsString($bulkCommodity->SKU, $request['failReason']);
            $this->assertStringContainsString($bulkCommodity2->SKU, $request['failReason']);
        });
        $instance->handle();
    }


    /**
     * @desc  测试带面单出库单确认状态 - 当 TemuQueryBulkBatchOrderList 已被删除时
     * @group Temu
     * @return void
     * @throws LogicException
     */
    public function testBulkOrderConfirmStatusWhenBatchOrderListAlreadyDeleted()
    {
        // 创建关联数据
        $batchOrderList = factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['user_id' => $this->user->id]);
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'    => $this->user->id,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 绑定关联并设置初始状态
        $batchOrderList->bulk_outbound_order_id = $bulkOrder->id;
        $batchOrderList->state = TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED;
        $batchOrderList->save();

        // 预断言：初始状态
        $this->assertNull($batchOrderList->delete_reason);
        $this->assertNull($batchOrderList->deleted_at);
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, $batchOrderList->state);

        // 软删除 TemuQueryBulkBatchOrderList（目标场景：列表已被删除）
        $batchOrderList->delete();
        $this->assertNotNull($batchOrderList->fresh()->deleted_at);

        // 使用 Fake，若有推送则失败
        $instance = new FakeCustomerLabelOrderConfirmStatus($batchOrderList);
        $instance->setTestFunc(function () {
            $this->fail('sendRequest should not be called when bulk batch order list is already deleted.');
        });

        // 执行
        $instance->handle();

        // 断言：未发生任何修改（保持已删除状态，且不写入删除原因）
        $this->assertEquals(TemuQueryCustomerLabelBatchOrderList::STATE_ACCEPTED, optional($batchOrderList->fresh())->state);
        $this->assertNull(optional($batchOrderList->fresh())->delete_reason);
        $this->assertNotNull(optional($batchOrderList->fresh())->deleted_at);
    }
}

// @codingStandardsIgnoreStart
class FakeCustomerLabelOrderConfirmStatus extends CustomerLabelOrderConfirmStatus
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

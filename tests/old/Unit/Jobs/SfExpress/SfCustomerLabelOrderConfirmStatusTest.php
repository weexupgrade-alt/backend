<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfCustomerLabelOrderConfirmStatus;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Throwable;

class SfCustomerLabelOrderConfirmStatusTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 保证测试相关逻辑获取到测试用户
        config(['sf_express.test.user_id' => $this->userId]);
    }

    /**
     * 构造一个最小可用的 SfCustomerLabelOrder 记录
     */
    private function makeSfOrder(OutboundOrder $outboundOrder, array $overrides = []): SfCustomerLabelOrder
    {
        $base = [
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1, // 非严格外键，测试占位
            'user_id'           => $this->userId,
            'state'             => SfCustomerLabelOrder::STATE_ACCEPTED,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            // 收件信息（非空）
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ];
        return SfCustomerLabelOrder::create(array_replace($base, $overrides));
    }

    /**
     * @group SfExpress
     * 当顺丰出库单已被软删除时，任务应直接返回且不作更改
     * @throws LogicException|Throwable
     */
    public function testConfirmStatusEarlyReturnWhenSfOrderAlreadyDeleted(): void
    {
        // 出库单（客户标签类型），指定仓库，避免库存查询问题
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrder($bulkOrder);
        // 软删除目标记录
        $sfOrder->delete();

        // 执行 Job
        $job = new SfCustomerLabelOrderConfirmStatus($sfOrder);
        $job->handle();

        // 断言：仍为软删除、未写入异常原因（无副作用）
        $this->assertNotNull(SfCustomerLabelOrder::withTrashed()->find($sfOrder->id)?->deleted_at);
        $this->assertNull(SfCustomerLabelOrder::withTrashed()->find($sfOrder->id)?->abnormal_reason);
    }

    /**
     * @group SfExpress
     * 库存不足场景：应写入 abnormal_reason，并将状态由 accepted 回滚至 draft
     * @throws LogicException|Throwable
     */
    public function testConfirmStatusInsufficientInventorySetsAbnormalReasonAndRollbackState(): void
    {
        // 出库单（客户标签类型），仓库固定为 1
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);

        // 创建两个商品，并添加到出库单明细（绝大多数测试环境下可用库存为 0 -> 触发不足）
        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $c2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);
        $bulkOrder->items()->create(['commodity_id' => $c2->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrder($bulkOrder);
        // 确保当前状态为 accepted（直接更新，避免触发事件中的二次派发）
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();
        $sfOrder = $sfOrder->fresh();

        // 执行 Job
        $job = new SfCustomerLabelOrderConfirmStatus($sfOrder);
        $job->handle();

        // 断言：取消并软删除；写入异常与删除原因；异常中包含 SKU 关键信息
        $fresh = SfCustomerLabelOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($fresh->deleted_at, 'sf order should be soft deleted after confirm_fail');
        $this->assertEquals(SfCustomerLabelOrder::STATE_CANCELLED, $fresh->state, 'state should change to cancelled after confirm_fail');
        $this->assertNotEmpty($fresh->abnormal_reason, 'abnormal_reason should be set');
        $this->assertEquals(SfCustomerLabelOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL, $fresh->delete_reason, 'delete_reason should be confirm_fail');
        $this->assertTrue(
            str_contains($fresh->abnormal_reason, (string)$c1->SKU) || str_contains($fresh->abnormal_reason, (string)$c2->SKU),
            'abnormal_reason should mention at least one insufficient SKU'
        );
        // 关联的出库单也会被软删除
        $freshOutbound = OutboundOrder::withTrashed()->find($bulkOrder->id);
        $this->assertNotNull($freshOutbound->deleted_at, 'bulk outbound order should be soft deleted after confirm_fail');
    }

    /**
     * @group SfExpress
     * 确认出库单时应将 Job 推入队列（模型方法 confirmBulkOutboundOrder）
     * @throws LogicException
     */
    public function testConfirmBulkOutboundOrderQueuesJob(): void
    {
        Queue::fake();

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrder($bulkOrder);


        // 触发模型内派发
        $sfOrder->confirmBulkOutboundOrder();

        Queue::assertPushedOn('sf-express:bulk-order-confirm-status', SfCustomerLabelOrderConfirmStatus::class);
    }

    /**
     * @group SfExpress
     * 确认失败时应构建正确地推送数据并发送：校验 pushType、uri、业务数据与日志附加字段
     * @throws LogicException|Throwable
     */
    public function testConfirmFailBuildsAndSendsCorrectPayload(): void
    {
        // 出库单（客户标签类型），仓库固定为 1，构造库存不足场景
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);

        $c1 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $c2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $bulkOrder->items()->create(['commodity_id' => $c1->id, 'count' => 1]);
        $bulkOrder->items()->create(['commodity_id' => $c2->id, 'count' => 1]);

        $sfOrder = $this->makeSfOrder($bulkOrder, [
            'state' => SfCustomerLabelOrder::STATE_ACCEPTED,
        ]);
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $job = new FakeSfCustomerLabelOrderConfirmStatus($sfOrder);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder, $c1, $c2) {
            // pushType 与 uri
            $this->assertSame('sf-customer-label-order-confirm-fail', $pushType);
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.uri'), $uri);

            // 业务数据结构
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.service'), $request['serviceCode'] ?? '');
            $this->assertNotEmpty($request['requestId'] ?? null);

            $reqData = $request['requestData'] ?? [];
            $this->assertSame($sfOrder->company_code, $reqData['companyCode'] ?? null);
            $this->assertSame('ISCO_ORDER_CANCEL', $reqData['portalFunctionType'] ?? null);

            $input = $reqData['inputData'] ?? [];
            $this->assertSame($sfOrder->warehouse_code, $input['warehouseCode'] ?? null);
            $this->assertSame($sfOrder->erp_order, $input['erpNo'] ?? null);
            $this->assertNotEmpty($input['cancelReason'] ?? null);
            $this->assertTrue(
                str_contains($input['cancelReason'], (string)$c1->SKU) || str_contains($input['cancelReason'], (string)$c2->SKU),
                'cancelReason should mention at least one insufficient SKU'
            );

            // 日志附加
            $this->assertSame($pushType, $logAppend['push_type'] ?? null);
            $this->assertSame($sfOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($bulkOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_customer_label_order_id'] ?? null);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);
    }
}

// @codingStandardsIgnoreStart
class FakeSfCustomerLabelOrderConfirmStatus extends SfCustomerLabelOrderConfirmStatus
{
    public bool $called = false;
    public array $seen = [];
    private $testFunc;

    public function sendRequestJson(array $request, array $logAppend, string $pushType, string $uri): ?array
    {
        $this->called = true;
        $this->seen = compact('request', 'logAppend', 'pushType', 'uri');
        if (is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $request, $logAppend, $pushType, $uri);
        }
        return ['success' => true];
    }

    public function setTestFunc($func): void
    {
        $this->testFunc = $func;
    }
}
// @codingStandardsIgnoreEnd

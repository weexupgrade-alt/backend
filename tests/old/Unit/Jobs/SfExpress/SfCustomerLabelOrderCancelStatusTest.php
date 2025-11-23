<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfCustomerLabelOrderCancelStatus;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\CustomerLabelOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;
use Throwable;

class SfCustomerLabelOrderCancelStatusTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);
    }

    private function makeSfOrder(OutboundOrder $outboundOrder, array $overrides = []): SfCustomerLabelOrder
    {
        $base = [
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1,
            'user_id'           => $this->userId,
            'state'             => SfCustomerLabelOrder::STATE_ACCEPTED,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            // 必填收件信息字段
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
        ];
        return SfCustomerLabelOrder::create(array_replace($base, $overrides));
    }

    /**
     * 当出库单已被软删除时，任务应直接返回且不作任何更改
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testCancelStatusEarlyReturnWhenOutboundOrderAlreadyDeleted(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder);
        // 强制将状态设置为 accepted，避免状态机初始为 draft 导致断言失败
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();
        $sfOrder = $sfOrder->fresh();
        // 初始断言
        $this->assertEquals(SfCustomerLabelOrder::STATE_ACCEPTED, $sfOrder->state);
        $this->assertNull($sfOrder->abnormal_reason);

        // 软删除出库单，触发 early return 分支
        $bulkOrder->delete();
        $this->assertNotNull($bulkOrder->fresh()->deleted_at);

        $job = new SfCustomerLabelOrderCancelStatus($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_DRAFT);
        $job->handle();

        // 仍保持原状态与字段不变
        $fresh = $sfOrder->fresh();
        $this->assertEquals(SfCustomerLabelOrder::STATE_ACCEPTED, $fresh->state);
        $this->assertNull($fresh->abnormal_reason);
    }

    /**
     * 正常回滚场景：写入 abnormal_reason 和 delete_reason，并将状态切换为 cancelled，且软删除顺丰订单与出库单
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testCancelStatusSystemRollbackSetsReasonCancelsAndSoftDeletes(): void
    {
        // 拦截对 SF 的 HTTP 请求，返回成功结构
        Http::fake([
            '*' => Http::response([
                'apiResultCode' => 'A1000',
                'apiResultData' => ['code' => 1]
            ], 200)
        ]);

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder, [
            'state' => SfCustomerLabelOrder::STATE_ACCEPTED,
        ]);
        // 确保当前状态为 accepted
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $job = new SfCustomerLabelOrderCancelStatus($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_DRAFT);
        $job->handle();

        // 顺丰订单应当被软删除，状态切换为 cancelled，且写入删除原因
        $freshSf = SfCustomerLabelOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($freshSf->deleted_at, 'sf order should be soft deleted');
        $this->assertEquals(SfCustomerLabelOrder::STATE_CANCELLED, $freshSf->state, 'state should change to cancelled');
        $this->assertEquals(SfCustomerLabelOrder::DELETE_REASON_SYSTEM_ROLLBACK, $freshSf->abnormal_reason, 'abnormal_reason should be system rollback');
        $this->assertEquals(SfCustomerLabelOrder::DELETE_REASON_SYSTEM_ROLLBACK, $freshSf->delete_reason, 'delete_reason should be system rollback');

        // 关联的出库单也会被软删除
        $freshOutbound = OutboundOrder::withTrashed()->find($bulkOrder->id);
        $this->assertNotNull($freshOutbound->deleted_at, 'bulk outbound order should be soft deleted');
    }

    /**
     * 事件处理器应当将 Job 推入指定队列（afterCommit 可直接生效，无事务时立即派发）
     *
     * @group SfExpress
     * @throws LogicException
     */
    public function testCancelStatusJobQueuedByEventHandler(): void
    {
        Queue::fake();

        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $this->makeSfOrder($bulkOrder);

        $event = new StateMachineAfterEvent($bulkOrder, OutboundOrder::class, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_DRAFT);
        $handler = new CustomerLabelOrderEventHandler();
        $handler->handle($event);

        Queue::assertPushedOn('sf-express:customer-label-order-cancel-status', SfCustomerLabelOrderCancelStatus::class);
    }

    /**
     * 校验取消回传的推送数据与日志附加字段
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testCancelStatusBuildsAndSendsCorrectPayload(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder, [
            'state' => SfCustomerLabelOrder::STATE_ACCEPTED,
        ]);
        // 确保当前状态为 accepted
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $job = new FakeSfCustomerLabelOrderCancelStatus($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_DRAFT);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder) {
            // pushType 与 uri
            $this->assertSame('customer-label-order-system-rollback', $pushType);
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
            $this->assertSame(SfCustomerLabelOrder::DELETE_REASON_SYSTEM_ROLLBACK, $input['cancelReason'] ?? null);

            // 日志附加
            $this->assertSame($sfOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertEquals($bulkOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['outbound_order_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_customer_label_order_id'] ?? null);
            $this->assertSame(OutboundOrder::STATE_WAITING_FOR_SORT, $logAppend['fromState'] ?? '');
            $this->assertSame(ShippingOrder::STATE_DRAFT, $logAppend['toState'] ?? '');

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);
    }
}

// @codingStandardsIgnoreStart
class FakeSfCustomerLabelOrderCancelStatus extends SfCustomerLabelOrderCancelStatus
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

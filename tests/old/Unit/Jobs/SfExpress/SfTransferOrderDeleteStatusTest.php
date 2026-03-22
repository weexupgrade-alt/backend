<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Jobs\SfExpress\SfTransferOrderDeleteStatus;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Database\Seeders\TestingSeeder;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\FeatureTestCase;
use Throwable;

class SfTransferOrderDeleteStatusTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 确保测试逻辑中的工具函数取到稳定的测试用户
        config(['sf_express.test.user_id' => $this->userId]);
    }

    /**
     * 构造一个最小可用的 SfTransferOrder 记录
     */
    private function makeSfOrder(OutboundOrder $outboundOrder, array $overrides = []): SfTransferOrder
    {
        $base = [
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1,
            'user_id'           => $this->userId,
            'state'             => SfTransferOrder::STATE_ACCEPTED,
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
        return SfTransferOrder::create(array_replace($base, $overrides));
    }

    /**
     * 创建一个指定状态的 SfTransferOrder 记录（绕过状态机的 creating 事件）
     */
    private function makeSfOrderWithState(OutboundOrder $outboundOrder, string $state): SfTransferOrder
    {
        $id = (int)(new Snowflake())->id();
        $now = now()->toDateTimeString();

        DB::table('sf_transfer_orders')->insert([
            'id'                => $id,
            'outbound_order_id' => $outboundOrder->id,
            'sf_user_id'        => 1,
            'user_id'           => $this->userId,
            'state'             => $state,
            'transaction_id'    => SfTools::makeUniqueTransactionId(),
            'company_code'      => $this->companyCode,
            'warehouse_code'    => 'IL1',
            'erp_order'         => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'shipment_id'       => 'SHIP' . $this->faker->unique()->randomNumber(6, true),
            'receiver_company'  => 'ACME LTD',
            'receiver_name'     => 'John Doe',
            'receiver_zip_code' => '10001',
            'receiver_country'  => 'US',
            'receiver_address'  => '123 Test Street',
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        return SfTransferOrder::find($id);
    }

    /**
     * 当找不到顺丰转运出库单时，应直接返回且不做任何请求
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testDeleteStatusEarlyReturnWhenSfOrderNotFound(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->handle();

        // 未找到 sf 订单时，应当直接返回，未触发推送
        $this->assertFalse($job->called);
        $this->assertEmpty($job->seen);
    }

    /**
     * 管理员删除转运出库单：应构建正确地推送数据并发送，且写入删除原因并取消（软删除）
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testDeleteStatusBuildsAndSendsCorrectPayload(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder, [
            'state' => SfTransferOrder::STATE_ACCEPTED,
        ]);
        // 确保当前状态为 accepted
        $sfOrder->state = SfTransferOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $fromState = OutboundOrder::STATE_SORTED;
        $toState = OutboundOrder::STATE_SORTED;

        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, $fromState, $toState);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder, $fromState, $toState) {
            // pushType 与 uri
            $this->assertSame('sf-transfer-order-admin-delete-status', $pushType);
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.uri'), $uri);

            // 业务数据结构
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.service'), $request['serviceCode'] ?? '');
            $this->assertNotEmpty($request['requestId'] ?? null);

            $reqData = $request['requestData'] ?? [];
            $this->assertSame($sfOrder->company_code, $reqData['companyCode'] ?? null);
            $this->assertSame('ISCO_ORDER_CANCEL', $reqData['portalFunctionType'] ?? null);

            $input = $reqData['inputData'] ?? [];
            $this->assertSame($sfOrder->warehouse_code, $input['warehouseCode'] ?? null);
            $this->assertSame($sfOrder->company_code, $input['customerCode'] ?? null);
            $this->assertSame($sfOrder->erp_order, $input['erpNo'] ?? null);
            $this->assertSame(SfTransferOrder::DELETE_REASON_ADMIN_DELETE, $input['cancelReason'] ?? null);

            // 日志附加
            $this->assertSame($pushType, $logAppend['push_type'] ?? null);
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.service'), $logAppend['service'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['outbound_orders_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_transfer_order_id'] ?? null);
            $this->assertEquals($bulkOrder->user_id, $logAppend['user_id'] ?? null);
            $this->assertSame($sfOrder->company_code, $logAppend['sf_company_code'] ?? null);
            $this->assertSame($fromState, $logAppend['from_state'] ?? null);
            $this->assertSame($toState, $logAppend['to_state'] ?? null);

            return ['success' => true];
        });

        $job->handle();
        $this->assertTrue($job->called);
        $this->assertNotEmpty($job->seen);

        // 顺丰订单应当被软删除，状态切换为 cancelled，且写入删除原因
        $freshSf = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($freshSf->deleted_at, 'sf order should be soft deleted');
        $this->assertEquals(SfTransferOrder::STATE_CANCELLED, $freshSf->state, 'state should change to cancelled');
        $this->assertEquals(SfTransferOrder::DELETE_REASON_ADMIN_DELETE, $freshSf->delete_reason, 'delete_reason should be admin delete');

        // 关联的出库单也会被软删除
        $freshOutbound = OutboundOrder::withTrashed()->find($bulkOrder->id);
        $this->assertNotNull($freshOutbound->deleted_at, 'bulk outbound order should be soft deleted');
    }

    /**
     * @group SfExpress
     * 测试 batchUuidAndUsers 参数能被正确设置
     * @throws Throwable
     */
    public function testHandleWithBatchUuidAndUsers(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $batchUuidAndUsers = [
            'uuid'      => 'test-uuid-12345',
            'user_id'   => $this->userId,
            'role_name' => 'admin',
        ];

        // 执行 Job（没有 SfTransferOrder，会早返回）
        $job = new SfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED, $batchUuidAndUsers);
        $job->handle();

        // 断言：正常执行完成，无异常
        $this->assertTrue(true);
    }

    /**
     * @group SfExpress
     * 测试构造函数参数正确赋值
     */
    public function testConstructorAssignsPropertiesCorrectly(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $fromState = OutboundOrder::STATE_SORTED;
        $toState = OutboundOrder::STATE_SORTED;
        $batchUuidAndUsers = [
            'uuid'      => 'test-uuid-12345',
            'user_id'   => $this->userId,
            'role_name' => 'admin',
        ];

        $job = new SfTransferOrderDeleteStatus($bulkOrder, $fromState, $toState, $batchUuidAndUsers);

        // 使用反射检查私有属性
        $reflection = new ReflectionClass($job);

        $outboundOrderProp = $reflection->getProperty('outboundOrder');
        $this->assertSame($bulkOrder, $outboundOrderProp->getValue($job));

        $fromStateProp = $reflection->getProperty('fromState');
        $this->assertSame($fromState, $fromStateProp->getValue($job));

        $toStateProp = $reflection->getProperty('toState');
        $this->assertSame($toState, $toStateProp->getValue($job));

        $batchUuidAndUsersProp = $reflection->getProperty('batchUuidAndUsers');
        $this->assertSame($batchUuidAndUsers, $batchUuidAndUsersProp->getValue($job));
    }

    /**
     * @group SfExpress
     * 测试构造函数默认参数为 null
     */
    public function testConstructorDefaultBatchUuidAndUsersIsNull(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $job = new SfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);

        $reflection = new ReflectionClass($job);
        $batchUuidAndUsersProp = $reflection->getProperty('batchUuidAndUsers');
        $this->assertNull($batchUuidAndUsersProp->getValue($job));
    }

    /**
     * @group SfExpress
     * 测试异常处理：当状态机无法执行 cancel 事件时（状态不允许），应回滚事务且不发送请求
     * @throws Throwable
     */
    public function testHandleRollsBackTransactionWhenStateMachineCannotCancel(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        // 使用原生 SQL 创建一个状态为 shipped 的 SfTransferOrder，绕过状态机的 creating 事件
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_SHIPPED);

        // 验证状态确实是 shipped
        $this->assertEquals(SfTransferOrder::STATE_SHIPPED, $sfOrder->state);

        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->handle();

        // 异常被捕获，事务回滚，请求未被发送
        $this->assertFalse($job->called, 'sendRequestJson should not be called when state machine cannot cancel');
        $this->assertEmpty($job->seen);

        // 顺丰订单未被软删除（事务回滚）
        $freshSf = SfTransferOrder::find($sfOrder->id);
        $this->assertNotNull($freshSf, 'sf order should still exist');
        $this->assertNull($freshSf->deleted_at, 'sf order should NOT be soft deleted due to rollback');
        $this->assertNull($freshSf->delete_reason, 'delete_reason should NOT be set due to rollback');

        // 关联的出库单也未被软删除
        $freshOutbound = OutboundOrder::find($bulkOrder->id);
        $this->assertNotNull($freshOutbound, 'bulk outbound order should still exist');
        $this->assertNull($freshOutbound->deleted_at, 'bulk outbound order should NOT be soft deleted');
    }

    /**
     * @group SfExpress
     * 测试从 draft 状态也可以正常执行 cancel 事件
     * @throws Throwable
     */
    public function testHandleCanCancelFromDraftState(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        // 使用原生 SQL 创建一个状态为 draft 的 SfTransferOrder
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_DRAFT);

        // 验证状态确实是 draft
        $this->assertEquals(SfTransferOrder::STATE_DRAFT, $sfOrder->state);

        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->handle();

        // 请求应该被发送
        $this->assertTrue($job->called, 'sendRequestJson should be called when cancel is successful');

        // 顺丰订单应当被软删除，状态切换为 cancelled
        $freshSf = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($freshSf->deleted_at, 'sf order should be soft deleted');
        $this->assertEquals(SfTransferOrder::STATE_CANCELLED, $freshSf->state, 'state should change to cancelled');
    }

    /**
     * @group SfExpress
     * 测试从 accepted 状态可以正常执行 cancel 事件
     * @throws Throwable
     */
    public function testHandleCanCancelFromAcceptedState(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        // 使用原生 SQL 创建一个状态为 accepted 的 SfTransferOrder
        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        // 验证状态确实是 accepted
        $this->assertEquals(SfTransferOrder::STATE_ACCEPTED, $sfOrder->state);

        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->handle();

        // 请求应该被发送
        $this->assertTrue($job->called, 'sendRequestJson should be called when cancel is successful');

        // 顺丰订单应当被软删除，状态切换为 cancelled
        $freshSf = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($freshSf->deleted_at, 'sf order should be soft deleted');
        $this->assertEquals(SfTransferOrder::STATE_CANCELLED, $freshSf->state, 'state should change to cancelled');

        // 关联的出库单也会被软删除
        $freshOutbound = OutboundOrder::withTrashed()->find($bulkOrder->id);
        $this->assertNotNull($freshOutbound->deleted_at, 'bulk outbound order should be soft deleted');
    }

    /**
     * @group SfExpress
     * 测试 delete_reason 被正确设置
     * @throws Throwable
     */
    public function testHandleSetsDeleteReasonCorrectly(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $sfOrder = $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->handle();

        // 验证 delete_reason 被正确设置
        $freshSf = SfTransferOrder::withTrashed()->find($sfOrder->id);
        $this->assertEquals(SfTransferOrder::DELETE_REASON_ADMIN_DELETE, $freshSf->delete_reason);
    }

    /**
     * @group SfExpress
     * 测试请求中的 portalFunctionType 为 ISCO_ORDER_CANCEL
     * @throws Throwable
     */
    public function testHandleSendsCorrectPortalFunctionType(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => ShippingOrder::TYPE_TRANSFER,
            'warehouse_id' => 1,
        ]);

        $this->makeSfOrderWithState($bulkOrder, SfTransferOrder::STATE_ACCEPTED);

        $capturedRequest = null;
        $job = new FakeSfTransferOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use (&$capturedRequest) {
            $capturedRequest = $request;
            return ['success' => true];
        });

        $job->handle();

        $this->assertNotNull($capturedRequest);
        $this->assertEquals('ISCO_ORDER_CANCEL', $capturedRequest['requestData']['portalFunctionType']);
    }
}

// @codingStandardsIgnoreStart
class FakeSfTransferOrderDeleteStatus extends SfTransferOrderDeleteStatus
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

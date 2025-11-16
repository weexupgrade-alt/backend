<?php

namespace Tests\old\Unit\Jobs\SfExpress;

use App\Jobs\SfExpress\SfCustomerLabelOrderDeleteStatus;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Throwable;

class SfCustomerLabelOrderDeleteStatusTest extends FeatureTestCase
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
     * 构造一个最小可用的 SfCustomerLabelOrder 记录
     */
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
     * 当找不到顺丰出库单时，应直接返回且不做任何请求
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testDeleteStatusEarlyReturnWhenSfOrderNotFound(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);

        $job = new FakeSfCustomerLabelOrderDeleteStatus($bulkOrder, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_SORTED);
        $job->handle();

        // 未找到 sf 订单时，应当直接返回，未触发推送
        $this->assertFalse($job->called);
        $this->assertEmpty($job->seen);
    }

    /**
     * 管理员删除出库单：应构建正确地推送数据并发送，且写入删除原因并取消（软删除）
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testDeleteStatusBuildsAndSendsCorrectPayload(): void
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

        $fromState = OutboundOrder::STATE_SORTED;
        $toState = OutboundOrder::STATE_SORTED;

        $job = new FakeSfCustomerLabelOrderDeleteStatus($bulkOrder, $fromState, $toState);
        $job->setTestFunc(function (array $request, array $logAppend, string $pushType, string $uri) use ($sfOrder, $bulkOrder, $fromState, $toState) {
            // pushType 与 uri
            $this->assertSame('sf-customer-label-order-admin-delete-status', $pushType);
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
            $this->assertSame(SfCustomerLabelOrder::DELETE_REASON_ADMIN_DELETE, $input['cancelReason'] ?? null);

            // 日志附加
            $this->assertSame($pushType, $logAppend['push_type'] ?? null);
            $this->assertSame(config('sf_express.common_service.customer-label-order-delete-status.service'), $logAppend['service'] ?? null);
            $this->assertEquals($bulkOrder->id, $logAppend['bulk_outbound_orders_id'] ?? null);
            $this->assertEquals($sfOrder->id, $logAppend['sf_customer_label_orders_id'] ?? null);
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
        $freshSf = SfCustomerLabelOrder::withTrashed()->find($sfOrder->id);
        $this->assertNotNull($freshSf->deleted_at, 'sf order should be soft deleted');
        $this->assertEquals(SfCustomerLabelOrder::STATE_CANCELLED, $freshSf->state, 'state should change to cancelled');
        $this->assertEquals(SfCustomerLabelOrder::DELETE_REASON_ADMIN_DELETE, $freshSf->delete_reason, 'delete_reason should be admin delete');

        // 关联的出库单也会被软删除
        $freshOutbound = OutboundOrder::withTrashed()->find($bulkOrder->id);
        $this->assertNotNull($freshOutbound->deleted_at, 'bulk outbound order should be soft deleted');
    }
}

// @codingStandardsIgnoreStart
class FakeSfCustomerLabelOrderDeleteStatus extends SfCustomerLabelOrderDeleteStatus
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

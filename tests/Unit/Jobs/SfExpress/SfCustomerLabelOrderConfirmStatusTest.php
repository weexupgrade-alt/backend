<?php
// phpcs:ignoreFile

namespace Tests\Unit\Jobs\SfExpress;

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
     * @throws LogicException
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
     * @throws LogicException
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

        // 断言：回滚到 draft；写入异常原因；异常中包含 SKU 关键信息
        $fresh = $sfOrder->fresh();
        $this->assertEquals(SfCustomerLabelOrder::STATE_DRAFT, $fresh->state, 'state should rollback to draft after confirm_fail');
        $this->assertNotEmpty($fresh->abnormal_reason, 'abnormal_reason should be set');
        $this->assertTrue(
            str_contains($fresh->abnormal_reason, (string)$c1->SKU) || str_contains($fresh->abnormal_reason, (string)$c2->SKU),
            'abnormal_reason should mention at least one insufficient SKU'
        );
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
}

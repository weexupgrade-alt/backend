<?php
// phpcs:ignoreFile

namespace Tests\Unit\Jobs\SfExpress;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\SfExpress\SfCustomerLabelOrderCancelStatus;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\ShippingOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\CustomerLabelOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Foundation\Testing\WithFaker;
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
     * 正常回滚场景：写入 abnormal_reason 为系统回滚，并将状态从 accepted 回退至 draft
     *
     * @group SfExpress
     * @throws Throwable
     */
    public function testCancelStatusSystemRollbackSetsAbnormalReasonAndRollbackState(): void
    {
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id'      => $this->userId,
            'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $sfOrder = $this->makeSfOrder($bulkOrder, [
            'state' => SfCustomerLabelOrder::STATE_ACCEPTED,
        ]);
        // 状态机默认初始为 draft，这里再次强制为 accepted，确保后续 confirm_fail 可执行
        $sfOrder->state = SfCustomerLabelOrder::STATE_ACCEPTED;
        $sfOrder->save();

        $job = new SfCustomerLabelOrderCancelStatus($bulkOrder, OutboundOrder::STATE_WAITING_FOR_SORT, ShippingOrder::STATE_DRAFT);
        $job->handle();

        $fresh = $sfOrder->fresh();
        $this->assertEquals(SfCustomerLabelOrder::STATE_DRAFT, $fresh->state, 'state should rollback to draft');
        $this->assertEquals(SfCustomerLabelOrder::DELETE_REASON_SYSTEM_ROLLBACK, $fresh->abnormal_reason, 'abnormal_reason should be system rollback');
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
}

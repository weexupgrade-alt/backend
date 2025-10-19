<?php

namespace Tests\Unit\Jobs\SfExpress;

use App\Commodity;
use App\Events\StateMachineAfterEvent;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderStatusChange;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\InboundOrderOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

/**
 * InboundOrderOrderEventHandler 单元测试类
 * 测试顺丰入库单状态机事件处理器
 */
class InboundOrderOrderEventHandlerTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';
    private ?SfUser $sfUser = null;

    /**
     * 初始化测试环境
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);

        // 创建顺丰货主
        $this->sfUser = factory(SfUser::class)->create([
            'user_id'        => $this->userId,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
    }

    /**
     * 创建入库单和顺丰入库单
     *
     * @param array $inboundOrderOverrides  入库单额外属性
     * @param array $sfInboundOrderOverrides 顺丰入库单额外属性
     * @return array [$inboundOrder, $sfInboundOrder]
     */
    private function makeInboundOrderWithSfOrder(array $inboundOrderOverrides = [], array $sfInboundOrderOverrides = []): array
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->userId,
        ]);

        // 创建 SfCommodity 记录
        factory(SfCommodity::class)->create([
            'sf_user_id'     => $this->sfUser->id,
            'user_id'        => $this->userId,
            'commodity_id'   => $commodity->id,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'sku_no'         => 'SKU' . $this->faker->unique()->randomNumber(6, true),
            'state'          => SfCommodity::STATE_ACCEPTED,
        ]);

        // 创建入库单
        $inboundOrderBase = [
            'user_id'        => $this->userId,
            'warehouse_id'   => 1,
            'item_count'     => 10,
            'item_real_count' => 0,
        ];
        $inboundOrder = factory(InboundOrder::class)->create(array_replace($inboundOrderBase, $inboundOrderOverrides));
        $inboundOrder->state = InboundOrder::STATE_SHIPPING;
        $inboundOrder->save();
        // 创建顺丰入库单
        $sfInboundOrderBase = [
            'inbound_order_id'       => $inboundOrder->id,
            'sf_user_id'             => $this->sfUser->id,
            'user_id'                => $this->userId,
            'state'                  => SfInboundOrder::STATE_DRAFT,
            'transaction_id'         => SfTools::makeUniqueTransactionId(),
            'company_code'           => $this->companyCode,
            'warehouse_code'         => 'ZIPTO_IL1',
            'erp_order'              => 'ERP' . $this->faker->unique()->randomNumber(6, true),
            'receipt_id'             => 'RCP' . $this->faker->unique()->randomNumber(6, true),
            'erp_order_type'         => '2103',
            'sf_order_type'          => '10',
            'scheduled_receipt_date' => now(),
            'vendor_code'            => $this->companyCode,
        ];
        $sfInboundOrder = SfInboundOrder::create(array_replace($sfInboundOrderBase, $sfInboundOrderOverrides));
        $sfInboundOrder->state = SfInboundOrder::STATE_ACCEPTED;
        $sfInboundOrder->save();
        return [$inboundOrder, $sfInboundOrder];
    }

    /**
     * @group SfExpress
     * test - 入库单状态变更为已预约时应触发到仓事件和Job
     */
    public function testHandleWhenStateChangesToReserved(): void
    {
        Queue::fake();

        // 创建入库单和顺丰入库单
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        // 创建状态机事件
        $event = new StateMachineAfterEvent(
            $inboundOrder,
            InboundOrder::class,
            InboundOrder::STATE_SHIPPING,
            InboundOrder::STATE_RESERVED
        );

        // 处理事件
        $handler = new InboundOrderOrderEventHandler();
        $handler->handle($event);

        // 断言 - 确认顺丰状态变更Job被推送到队列
        Queue::assertPushedOn('sf-express:inbound-order-status-change', SfInboundOrderStatusChange::class, function ($job) use ($inboundOrder) {
            // 获取 Job 的属性
            $jobInboundOrder = $this->getPrivateValue($job, 'inboundOrder');
            $fromState = $this->getPrivateValue($job, 'fromState');
            $toState = $this->getPrivateValue($job, 'toState');
            $toSfState = $this->getPrivateValue($job, 'toSfState');

            // 验证 Job 参数
            return $jobInboundOrder->id === $inboundOrder->id
                && $fromState === InboundOrder::STATE_SHIPPING
                && $toState === InboundOrder::STATE_RESERVED
                && $toSfState === SfInboundOrder::STATE_SF_ARRIVED;
        });

        // 断言 - 顺丰入库单状态应该变更为已预约
        $sfInboundOrder->refresh();
        $this->assertEquals(SfInboundOrder::STATE_RESERVED, $sfInboundOrder->state);
    }

    /**
     * @group SfExpress
     * test - 从已预约状态变更为运输中应触发取消预约事件
     */
    public function testHandleWhenStateChangesFromReservedToShipping(): void
    {
        Queue::fake();

        // 创建入库单和顺丰入库单（状态为已预约）
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder(
            ['state' => InboundOrder::STATE_RESERVED],
            ['state' => SfInboundOrder::STATE_RESERVED]
        );
        $sfInboundOrder->state = SfInboundOrder::STATE_RESERVED;
        $sfInboundOrder->save();
        // 创建状态机事件
        $event = new StateMachineAfterEvent(
            $inboundOrder,
            InboundOrder::class,
            InboundOrder::STATE_RESERVED,
            InboundOrder::STATE_SHIPPING
        );

        // 处理事件
        $handler = new InboundOrderOrderEventHandler();
        $handler->handle($event);

        // 确认没有推送顺丰状态变更Job（因为取消预约不推送Job）
        Queue::assertNotPushed(SfInboundOrderStatusChange::class);

        // 顺丰入库单状态应该变更为运输中
        $sfInboundOrder->refresh();
        $this->assertEquals(SfInboundOrder::STATE_ACCEPTED, $sfInboundOrder->state);
    }

    /**
     * @group SfExpress
     * test - 当入库单没有关联顺丰订单时不触发任何操作
     */
    public function testHandleWhenInboundOrderHasNoSfInboundOrder(): void
    {
        Queue::fake();

        // 创建普通入库单（不关联顺丰订单）
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id'      => $this->userId,
            'warehouse_id' => 1,
            'state'        => InboundOrder::STATE_SHIPPING,
        ]);

        // 创建状态机事件
        $event = new StateMachineAfterEvent(
            $inboundOrder,
            InboundOrder::class,
            InboundOrder::STATE_SHIPPING,
            InboundOrder::STATE_RESERVED
        );

        // 处理事件
        $handler = new InboundOrderOrderEventHandler();
        $handler->handle($event);

        // 断言 - 确认没有推送任何Job
        Queue::assertNotPushed(SfInboundOrderStatusChange::class);
    }

    /**
     * @group SfExpress
     * test - 当状态变更为其他状态时不触发任何操作
     */
    public function testHandleWhenStateChangesToOtherStates(): void
    {
        Queue::fake();

        // 创建入库单和顺丰入库单
        [$inboundOrder] = $this->makeInboundOrderWithSfOrder(
            ['state' => InboundOrder::STATE_RESERVED]
        );

        // 创建状态机事件（变更为已上架状态）
        $event = new StateMachineAfterEvent(
            $inboundOrder,
            InboundOrder::class,
            InboundOrder::STATE_RESERVED,
            InboundOrder::STATE_ON_SHELVES
        );

        // 处理事件
        $handler = new InboundOrderOrderEventHandler();
        $handler->handle($event);

        // 确认没有推送任何Job
        Queue::assertNotPushed(SfInboundOrderStatusChange::class);
    }

    /**
     * @group SfExpress
     * test - putAwayChange 方法应该推送三个状态变更Job（卸货、收货、上架）
     */
    public function testPutAwayChangeDispatchesThreeStatusChanges(): void
    {
        Queue::fake();

        // 创建入库单和顺丰入库单
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder([
            'item_count'      => 10,
            'item_real_count' => 5, // 未达到全部上架的数量
        ]);

        // 设置顺丰入库单状态为已预约
        $sfInboundOrder->state = SfInboundOrder::STATE_RESERVED;
        $sfInboundOrder->save();

        // 调用 putAwayChange 方法
        $stockTakeId = 123456;
        $sfInboundOrder->putAwayChange($stockTakeId);

        // 断言 - 应该推送了 3 个 SfInboundOrderStatusChange Job
        Queue::assertPushed(SfInboundOrderStatusChange::class, 3);

        // 断言 - 卸货状态回传
        Queue::assertPushed(SfInboundOrderStatusChange::class, function ($job) use ($inboundOrder, $stockTakeId) {
            $toSfState = $this->getPrivateValue($job, 'toSfState');
            $jobStockTakeId = $this->getPrivateValue($job, 'stockTakeId');
            return $toSfState === SfInboundOrder::STATE_SF_UNLOAD && $jobStockTakeId === $stockTakeId;
        });

        // 断言 - 收货状态回传
        Queue::assertPushed(SfInboundOrderStatusChange::class, function ($job) use ($stockTakeId) {
            $toSfState = $this->getPrivateValue($job, 'toSfState');
            $jobStockTakeId = $this->getPrivateValue($job, 'stockTakeId');
            return $toSfState === SfInboundOrder::STATE_SF_RECEIVED && $jobStockTakeId === $stockTakeId;
        });

        // 断言 - 上架状态回传
        Queue::assertPushed(SfInboundOrderStatusChange::class, function ($job) use ($stockTakeId) {
            $toSfState = $this->getPrivateValue($job, 'toSfState');
            $jobStockTakeId = $this->getPrivateValue($job, 'stockTakeId');
            return $toSfState === SfInboundOrder::STATE_SF_SHELVED && $jobStockTakeId === $stockTakeId;
        });

        // 验证推送到正确的队列
        Queue::assertPushedOn('sf-express:inbound-order-status-change', SfInboundOrderStatusChange::class);
    }

    /**
     * @group SfExpress
     * test - putAwayChange 方法在上架数量达标时也应推送三个状态变更Job
     */
    public function testPutAwayChangeDispatchesThreeStatusChangesWhenQuantityMet(): void
    {
        Queue::fake();

        // 创建入库单和顺丰入库单（上架数量已达标）
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder([
            'item_count'      => 10,
            'item_real_count' => 10, // 已达到全部上架的数量
        ]);

        // 设置顺丰入库单状态为已预约
        $sfInboundOrder->state = SfInboundOrder::STATE_RESERVED;
        $sfInboundOrder->save();

        // 调用 putAwayChange 方法
        $stockTakeId = 123456;
        $sfInboundOrder->putAwayChange($stockTakeId);

        // 断言 - 应该推送了 3 个 SfInboundOrderStatusChange Job
        Queue::assertPushed(SfInboundOrderStatusChange::class, 3);

        // 断言 - 验证上架状态的Job参数（详情推送会在Job内部根据数量判断）
        Queue::assertPushed(SfInboundOrderStatusChange::class, function ($job) use ($inboundOrder, $stockTakeId) {
            $jobInboundOrder = $this->getPrivateValue($job, 'inboundOrder');
            $toSfState = $this->getPrivateValue($job, 'toSfState');
            $jobStockTakeId = $this->getPrivateValue($job, 'stockTakeId');

            // 验证入库单的上架数量已达标
            return $toSfState === SfInboundOrder::STATE_SF_SHELVED
                && $jobStockTakeId === $stockTakeId
                && $jobInboundOrder->item_real_count >= $jobInboundOrder->item_count;
        });
    }

    /**
     * @group SfExpress
     * test - putAwayChange 方法在已关单时不应推送任何Job
     */
    public function testPutAwayChangeDoesNotDispatchWhenClosed(): void
    {
        Queue::fake();

        // 创建入库单和顺丰入库单
        [$inboundOrder, $sfInboundOrder] = $this->makeInboundOrderWithSfOrder();

        // 设置顺丰入库单为已关单状态
        $sfInboundOrder->close_date = now();
        $sfInboundOrder->save();

        // 调用 putAwayChange 方法
        $stockTakeId = 123456;
        $sfInboundOrder->putAwayChange($stockTakeId);

        // 断言 - 因为已关单，不应该推送任何Job
        Queue::assertNotPushed(SfInboundOrderStatusChange::class);
    }
}

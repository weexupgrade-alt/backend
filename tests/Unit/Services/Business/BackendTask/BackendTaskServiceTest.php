<?php

namespace Tests\Unit\Services\Business\BackendTask;

use App\Exceptions\LogicException;
use App\Jobs\BackendTaskProcessJob;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskCreateManifests;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Business\BackendTask\BTaskOutboundOrdersDelete;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class BackendTaskServiceTest extends TestCase
{
    private array $targets;
    private array $originParams;

    public function setUp(): void
    {
        parent::setUp();
        $this->targets = ['target'];
        $this->originParams =  [];
    }

    /**
     * 任务仅允许实体类进行创建
     */
    public function testMakeNewWhenOnlyConcreteClassAllowed()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('只能在具体类中运行');
        BackendTaskService::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试任务不支持该用户类型
     */
    public function testMakeNewWhenUserTypeNotSupported()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('不支持此用户类型 ' . BackendTaskService::class);
        BTaskCreateManifests::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量为零
     */
    public function testMakeNewWhenTargetsIsZero()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为0');

        $targets = [];
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量超过最大值限制
     */
    public function testMakeNewWhenTargetsExceedMaxLimit()
    {
        $originTotal = BackendTaskService::$maxTargetsNum + 1;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为' . $originTotal . '，数目过大，请缩小筛选范围');

        $targets = array_fill(0, $originTotal, 'target');
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $this->originParams);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testMakeNewWhenSubsequenceTask()
    {
        $originParams['isSubsequenceTask'] = true;

        $targets = ['target'];
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);

        $this->assertFileExists(storage_path('logs/backend_task.log'));
        $this->assertStringContainsString(
            'isSubsequenceTask=true. count=' . count($targets),
            file_get_contents(storage_path('logs/backend_task.log'))
        );
    }

    /**
     * 测试异步确认任务成功
     */
    // phpcs:ignore StaticAnalysis.Sniffs.TestPathAndMethodMapping.AppMethodMissing
    public function testAsyncDealSuccessJobs()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create();
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $originParams = [];
        $targets = [$bulkOutboundOrder->id];

        $service = BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->asyncDealSuccessJobs($bulkOutboundOrder->id);

        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['succeed_num']);
    }

    /**
     * 测试异步确认任务失败（订单软删）
     * @group test12
     */
    public function testAsyncDealFailedJobsWhenOrderSoftDeleted()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create();
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();

        factory(OutboundOrderDeliveryBox::class)->create(['order_id' => $bulkOutboundOrder->id]);

        $originParams = [];
        $targets = [$bulkOutboundOrder->id];

        $service = BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);

        $bulkOutboundOrder->delete();
        $service->dealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));

        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);
    }

    /**
     * 测试异步确认任务失败（逻辑异常）
     * @group test12
     */
    public function testAsyncDealFailedJobsWhenLogicException()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create();
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();

        $originParams = [];
        $targets = [$bulkOutboundOrder->id];

        $service = BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->dealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));

        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);
    }

    /**
     * 测试异步任务执行后不允许重试
     */
    public function testAsyncDealFailedJobsWhenRetryIsNotAllowed()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create();
        $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();

        factory(OutboundOrderDeliveryBox::class)->create(['order_id' => $bulkOutboundOrder->id]);

        $originParams = [];
        $targets = [$bulkOutboundOrder->id];

        $service = BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->asyncDealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));

        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);

        // 重试任务
        $service->processJob($bulkOutboundOrder->id);
        $detail = $service->getDetails();

        $this->assertEquals(1, $detail['failed_num']);
    }

    /**
     * 指定用户批量确认 → 进入该用户专属队列
     */
    public function testQueueSelectionByRulesWhenSpecificUser()
    {
        Queue::fake();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse_id
        ]);

        $outboundOrder->state = OutboundOrder::STATE_DRAFT;
        $outboundOrder->save();

        $originParams = [];
        $targets = [$outboundOrder->id];

        $user = factory(User::class)->make(['id' => 82978]);

        $job = BTaskOutboundOrdersConfirm::makeNew($targets, $user, $originParams);
        $job->dispatch();

        Queue::assertPushedOn('backend_task_user_82978', BackendTaskProcessJob::class);
    }

    /**
     * 指定用户 + 任务类型不符 → 走默认队列
     */
    public function testQueueSelectionByRulesWhenWrongTaskType()
    {
        Queue::fake();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse_id
        ]);

        $outboundOrder->state = OutboundOrder::STATE_DRAFT;
        $outboundOrder->save();

        $originParams = [];
        $targets = [$outboundOrder->id];

        $user = factory(User::class)->make(['id' => 83177]);

        $job = BTaskOutboundOrdersDelete::makeNew($targets, $user, $originParams);
        $job->dispatch();

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    }

    /**
     * 普通用户批量确认（未超过100条）→ 默认队列
     */
    public function testQueueSelectionByRulesWhenCommonUser()
    {
        Queue::fake();

        $targets = [];
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse_id
        ]);

        $outboundOrder->state = OutboundOrder::STATE_DRAFT;
        $outboundOrder->save();

        $targets[] = $outboundOrder->id;
        $originParams = [];

        $user = factory(User::class)->make(['id' => 80001]);

        $job = BTaskOutboundOrdersConfirm::makeNew($targets, $user, $originParams);
        $job->dispatch();

        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);

        $model = $this->getPrivateValue($job, 'model');
        $this->assertEquals('backend_task', $model->queue_name);
    }

    /**
     * NX 锁冲突
     * @group test2
     */
    public function testProcessJobWhenNxLockConflict()
    {
        $lock = new SimpleRoughLock();

        $lock->delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');
        $lock->banByLockEX(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('系统正在对该子任务进行锁定中，请稍后再试。');

        $lock->banByLockEX(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');

        $lock->delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');
    }

    /**
     * VIP 用户队列空闲 → 返回用户专属队列
     */
    public function testQueueSelectionByRulesWhenVipUserQueueIdle()
    {
        Redis::shouldReceive('llen')
            ->once()
            ->with('queues:backend_task_user_83177')
            ->andReturn(0);

        $result = BTaskOutboundOrdersConfirm::queueSelectionByRules('outbound_orders_confirm', 83177);

        $this->assertEquals('backend_task_user_83177', $result);
    }

    /**
     * VIP 用户队列繁忙 → 选负载最小的 VIP 池队列
     */
    public function testQueueSelectionByRulesWhenVipPoolHasLowerLoad()
    {
        Redis::shouldReceive('llen')->with('queues:backend_task_user_83177')->andReturn(10);

        Redis::shouldReceive('llen')->with('queues:backend_task_vip_1')->andReturn(5);
        Redis::shouldReceive('llen')->with('queues:backend_task_vip_2')->andReturn(2);
        Redis::shouldReceive('llen')->with('queues:backend_task_vip_3')->andReturn(6);
        Redis::shouldReceive('llen')->with('queues:backend_task_vip_4')->andReturn(4);

        $result = BTaskOutboundOrdersConfirm::queueSelectionByRules('outbound_orders_confirm', 83177);

        $this->assertEquals('backend_task_vip_2', $result);
    }

    /**
     * 非 VIP 用户 → 公共池选负载最小队列
     */
    public function testQueueSelectionByRulesWhenCommonUserPool()
    {
        Config::set('backend_task.queueSelection', [
            'taskTypes' => ['outbound_orders_confirm'],
            'defaultQueue' => 'backend_task',
            'rules' => [
                'byUserId' => [],
                'vipQueuePool' => ['backend_task_vip_1'],
                'queuePool' => ['backend_task', 'backend_task_second'],
            ],
        ]);

        Redis::shouldReceive('llen')->with('queues:backend_task')->andReturn(3);
        Redis::shouldReceive('llen')->with('queues:backend_task_second')->andReturn(0);

        $result = BTaskOutboundOrdersConfirm::queueSelectionByRules('outbound_orders_confirm', 80000);

        $this->assertEquals('backend_task_second', $result);
    }
}

// @codingStandardsIgnoreEnd

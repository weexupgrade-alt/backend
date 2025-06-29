<?php

namespace Tests\Unit\Services\BackendTask;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Jobs\BackendTaskProcessJob;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\Services\Business\BackendTask\BTaskCreateManifests;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Business\BackendTask\BTaskOutboundOrdersDelete;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;
use Illuminate\Support\Facades\Config;

// @codingStandardsIgnoreStart
class BackendTaskServiceTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $user;
    private array $targets;
    private $originParams;

    public function setUp(): void
    {
        parent::setUp();
        $this->user = factory(User::class)->make();
        $this->targets = ['target'];
        $this->originParams = [];
        factory(Warehouse::class)->create([
            'id' => 1
        ]);
        // redis 重置
        $this->app['redis']->flushdb();
    }


    /**
     * 任务仅允许实体类进行创建
     */
    public function testCanOnlyRunInConcreteClass()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('只能在具体类中运行');
        BackendTaskService::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试任务不支持该用户类型
     */
    public function testUserTypeNotSupported()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('不支持此用户类型 ' . BackendTaskService::class);
        BTaskCreateManifests::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量为零
     */
    public function testTargetsIsZero()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为0');
        $targets = [];
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量超过最大值限制
     */
    public function testMaxTargetsNum()
    {
        $originTotal = BackendTaskService::$maxTargetsNum + 1;
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为' . $originTotal . '，数目过大，请缩小筛选范围');
        $targets = array_fill(0, $originTotal, 'target');
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $this->originParams);
    }


    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testIsSubsequenceTask()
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
    public function testAsyncDealSuccessJobs()
    {
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        // 创建锁

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->asyncDealSuccessJobs($bulkOutboundOrder->id);
        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['succeed_num']);
    }

    /**
     * 测试异步确认任务失败
     */
    public function testAsyncDealFailedJobs()
    {
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->asyncDealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));
        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);
    }

    /**
     * 测试异步确认任务失败
     * @group test12
     */
    public function testAsyncDealFailedJobs2()
    {
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->dealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));
        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);
    }

    /**
     * 测试异步确认任务失败
     * @group test12
     */
    public function testAsyncDealFailedJobs3()
    {
        $this->mockUserPanel([]);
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
    public function testTargetRetry()
    {
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->asyncDealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));
        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);
        //重试任务
        $service->processJob($bulkOutboundOrder->id);
        $detail = $service->getDetails();
        $this->assertEquals(1, $detail['failed_num']);// 进度没有变化
    }

    /**
     * 测试指定用户批量确认作业分配特定队列
     */
    public function testQueueSelectionByUserId()
    {
        Queue::fake();
        $this->mockUserPanel([]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1
        ]);
        $outboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $outboundOrder->save();
        $originParams = [];
        $targets = [$outboundOrder->id];
        $user = factory(User::class)->make([
            'id' => 82978
        ]);
        $job = BTaskOutboundOrdersConfirm::makeNew($targets, $user, $originParams);
        $job->dispatch();
        Queue::assertPushedOn('backend_task_user_82978', BackendTaskProcessJob::class);
    }

    /**
     * 测试指定用户其它任务类型（非批量确认）走默认队列
     * @group test2
     */
    public function testQueueSelectionByUserIdWrongType()
    {
        Queue::fake();
        $this->mockUserPanel([]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1
        ]);
        $outboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $outboundOrder->save();
        $originParams = [];
        $targets = [$outboundOrder->id];
        $user = factory(User::class)->make([
            'id' => 83177
        ]);
        $job = BTaskOutboundOrdersDelete::makeNew($targets, $user, $originParams);
        $job->dispatch();
        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
    }

    /**
     * 测试非指定用户批量确认超过100个订单走特定队列
     */
    public function testQueueName()
    {
        Queue::fake();
        $this->mockUserPanel([]);
        $targets = [];
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1
        ]);
        $outboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $outboundOrder->save();
        $targets[] = $outboundOrder->id;
        $originParams = [];
        $user = factory(User::class)->make([
            'id' => 80001
        ]);
        $job = BTaskOutboundOrdersConfirm::makeNew($targets, $user, $originParams);
        $job->dispatch();
        Queue::assertPushedOn('backend_task', BackendTaskProcessJob::class);
        $model = $this->getPrivateValue($job, 'model');
        $this->assertEquals('backend_task', $model->queue_name);
    }

    /**
     * 测试 NX锁定
     * @group test2
     */
    public function testLock()
    {
        $lock = new SimpleRoughLock();
        $lock->delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');
        $lock->banByLockEX(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');
        // 系统正在对该子任务进行锁定中，请稍后再试。
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('系统正在对该子任务进行锁定中，请稍后再试。');
        $lock->banByLockEX(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');
        // 删除锁
        $lock->delete(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':1');
    }

    /**
     * VIP 用户队列空闲 → 返回用户专属队列
     * @group testPool
     */
    public function testVipUserWithIdleQueue()
    {
        Redis::shouldReceive('llen')
            ->once()
            ->with('queues:backend_task_user_83177')
            ->andReturn(0);

        $result = BTaskOutboundOrdersConfirm::queueSelectionByRules('outbound_orders_confirm', 83177);

        $this->assertEquals('backend_task_user_83177', $result);
    }

    /**
     * VIP 用户队列占用 → 返回 VIP 池中负载最小的队列
     * @group testPool
     */
    public function testVipUserWithBusyQueue()
    {
        Redis::shouldReceive('llen')
            ->with('queues:backend_task_user_83177')->andReturn(10);

        Redis::shouldReceive('llen')
            ->with('queues:backend_task_vip_1')->andReturn(5);
        Redis::shouldReceive('llen')
            ->with('queues:backend_task_vip_2')->andReturn(2);
        Redis::shouldReceive('llen')
            ->with('queues:backend_task_vip_3')->andReturn(6);
        Redis::shouldReceive('llen')
            ->with('queues:backend_task_vip_4')->andReturn(4);

        $result = BTaskOutboundOrdersConfirm::queueSelectionByRules('outbound_orders_confirm', 83177);

        $this->assertEquals('backend_task_vip_2', $result);
    }

    /**
     * 非 VIP 用户 → 返回公共池中负载最小的队列
     * @group testPool
     */
    public function testCommonUserQueueSelection()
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
        Redis::shouldReceive('llen')
            ->with('queues:backend_task')->andReturn(3);
        Redis::shouldReceive('llen')
            ->with('queues:backend_task_second')->andReturn(0);

        $result = BTaskOutboundOrdersConfirm::queueSelectionByRules('outbound_orders_confirm', 80000);

        $this->assertEquals('backend_task_second', $result);
    }
}
// @codingStandardsIgnoreEnd


<?php

namespace Tests\Unit\Services\BackendTask;

use Mockery;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use App\BackendTask;
use App\Helper;
use App\Warehouse;
use App\User;
use App\Services\BackendTask\BackendTaskService;
use App\Services\BackendTask\BTaskCreateManifests;
use App\Services\Lock\LockDefine;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Cache;
use App\Services\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\AliLog;
use Illuminate\Support\Facades\Queue;
use App\Jobs\BackendTaskProcessJob;
use App\Services\BackendTask\BTaskOutboundOrdersDelete;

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
    }


    /**
     * 任务仅允许实体类进行创建
     */
    public function testCanOnlyRunInConcreteClass()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('can run only in concrete class.');
        BackendTaskService::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试任务不支持该用户类型
     */
    public function testUserTypeNotSupported()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(BackendTaskService::class . 'this user type is not supported.');
        BTaskCreateManifests::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量为零
     */
    public function testTargetsIsZero()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为0。');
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
        $this->expectExceptionMessage('当前可执行的标的数目为' . $originTotal . '，数目过大，请缩小筛选范围。');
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
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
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
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $originParams = [];
        $targets = [$bulkOutboundOrder->id];
        $service = BTaskBulkOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $service->asyncDealFailedJobs($bulkOutboundOrder->id, new LogicException('测试'));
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
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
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
    public function testQueueSelectionByTargetsCount()
    {
        Queue::fake();
        $this->mockUserPanel([]);
        $targets = [];
        for ($i = 0; $i < 100; $i++) {
            $outboundOrder = factory(OutboundOrder::class)->create([
                'warehouse_id' => 1
            ]);
            $outboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
            $outboundOrder->save();
            $targets[] = $outboundOrder->id;
        }
        $originParams = [];
        $user = factory(User::class)->make([
            'id' => 80001,
            'default_warehouse' => 1,
        ]);
        $job = BTaskOutboundOrdersConfirm::makeNew($targets, $user, $originParams);
        $job->dispatch();
        Queue::assertPushedOn('backend_task_massive_confirm', BackendTaskProcessJob::class);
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
}

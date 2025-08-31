<?php

namespace Tests\Commands\Sys;

use App\BackendTask;
use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Sys\PollTasksConcurrentLockCleanup;
use App\LockableOrder;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

// @codingStandardsIgnoreStart
class PollTasksConcurrentLockCleanupTest extends FeatureTestCase
{
    use MockeryPHPUnitIntegration;

    private $command;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        // 初始化命令
        $this->command = new PollTasksConcurrentLockCleanup();
        $reflector = new \ReflectionClass($this->command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new \Illuminate\Console\OutputStyle(
            new ArrayInput([]),
            new ConsoleOutput()
        );
        $property->setValue($this->command, $output);

        // Mock NotifyServer
        $this->mock(NotifyServer::class, function ($mock) {
            $mock->shouldReceive('sendError')->andReturn(null);
        });

        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    public function testHandle()
    {
        // 无数据情况
        // 清空 redis BackendTask:running
        Redis::del('BackendTask:running');
        $this->command->handle();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'type' => WarehouseStorage::TYPE_BOX,
            'is_transport' => false,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);

        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'state' => LockableOrder::STATE_CONFIRMING,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
            ]),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);
        // 创建一个存在 key 的出库单
        $order2 = factory(OutboundOrder::class)->create([
            'state' => LockableOrder::STATE_CONFIRMING,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
            ]),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);
        $key = "outbound_order:{$order2->id}:confirm_at";
        Redis::setex($key, 300, now()->toDateTimeString());
        // 对这个订单加锁
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order->id);
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order2->id);
        // 加入任务集合
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        // 创建一个 BackendTask 任务包含这个子任务 且任务已经完成了
        $task = factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask::STATUS_ENDED,
            'targets' => [
                $order->id => [
                    'id' => $order->id,
                    'type' => OutboundOrder::class,
                ],
                $order2->id => [
                    'id' => $order2->id,
                    'type' => OutboundOrder::class,
                ],
            ],
        ]);
        BackendTaskService::markRunning($task->id);

        $this->command->handle();

        $order->refresh();
        // 查询这个出库单状态应该已经是草稿状态了
        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order->state);
        // 检查这个锁是不是已经被删除了
        $this->assertFalse(
            SimpleRoughLock::isLockExists(
                SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order->id
            )
        );
    }

    /**
     * @test
     * 测试无运行中任务时的处理
     */
    public function testHandleWithNoRunningTasks()
    {
        // 清空 redis BackendTask:running
        Redis::del('BackendTask:running');
        
        $result = $this->command->handle();
        
        // 验证返回 true
        $this->assertTrue($result);
    }

    /**
     * @test
     * 测试非目标任务类型的处理
     */
    public function testHandleWithNonTargetTaskType()
    {
        // 创建一个非 BTaskOutboundOrdersConfirm 类型的任务
        $task = factory(BackendTask::class)->create([
            'type' => 'SomeOtherTaskType',
            'status' => BackendTask::STATUS_ENDED,
            'targets' => [1 => ['id' => 1]],
        ]);
        
        BackendTaskService::markRunning($task->id);
        
        $result = $this->command->handle();
        
        // 验证返回 true，任务应该被跳过
        $this->assertTrue($result);
        
        // 清理
        BackendTaskService::unmarkRunning($task->id);
    }

    /**
     * @test
     * 测试任务状态不是已结束的处理
     */
    public function testHandleWithNonEndedTaskStatus()
    {
        // 创建一个正在运行中的任务
        $task = factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask::STATUS_PROCESSING,
            'targets' => [1 => ['id' => 1]],
        ]);
        
        BackendTaskService::markRunning($task->id);
        
        $result = $this->command->handle();
        
        // 验证返回 true，任务应该被跳过
        $this->assertTrue($result);
        
        // 清理
        BackendTaskService::unmarkRunning($task->id);
    }

    /**
     * @test
     * 测试空 targets 的处理
     */
    public function testHandleWithEmptyTargets()
    {
        // 创建一个 targets 为空的任务
        $task = factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask::STATUS_ENDED,
            'targets' => [],
        ]);
        
        BackendTaskService::markRunning($task->id);
        
        $result = $this->command->handle();
        
        // 验证返回 true
        $this->assertTrue($result);
        
        // 清理
        BackendTaskService::unmarkRunning($task->id);
    }

    /**
     * @test
     * 测试订单不存在时的处理
     */
    public function testHandleWithNonExistentOrder()
    {
        $nonExistentOrderId = 999999;

        // 对不存在的订单加锁
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $nonExistentOrderId);

        // 创建一个任务包含不存在的订单
        $task = factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask::STATUS_ENDED,
            'targets' => [
                $nonExistentOrderId => [
                    'id' => $nonExistentOrderId,
                    'type' => OutboundOrder::class,
                    'status' => 200,
                ],
            ],
        ]);
        
        BackendTaskService::markRunning($task->id);

        $result = $this->command->handle();

        // 验证返回 true（即使订单不存在也不应该抛出异常）
        $this->assertTrue($result);
        
        // 验证锁已被删除
        $this->assertFalse(
            SimpleRoughLock::isLockExists(
                SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $nonExistentOrderId
            )
        );
    }


    /**
     * @test
     * 测试多个任务的处理
     */
    public function testHandleWithMultipleTasks()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 创建两个确认中的订单
        $order1 = factory(OutboundOrder::class)->create([
            'state' => LockableOrder::STATE_CONFIRMING,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'state' => LockableOrder::STATE_CONFIRMING,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        // 对这些订单加锁
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order1->id);
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order2->id);

        // 创建两个任务
        $task1 = factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask::STATUS_ENDED,
            'targets' => [
                $order1->id => [
                    'id' => $order1->id,
                    'type' => OutboundOrder::class,
                    'status' => 200,
                ],
            ],
        ]);

        $task2 = factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask::STATUS_ENDED,
            'targets' => [
                $order2->id => [
                    'id' => $order2->id,
                    'type' => OutboundOrder::class,
                    'status' => 200,
                ],
            ],
        ]);
        
        BackendTaskService::markRunning($task1->id);
        BackendTaskService::markRunning($task2->id);

        $result = $this->command->handle();

        // 验证返回 true
        $this->assertTrue($result);
        
        // 验证两个订单状态都已改变为草稿状态
        $order1->refresh();
        $order2->refresh();
        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order1->state);
        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order2->state);
        
        // 验证两个锁都已被删除
        $this->assertFalse(
            SimpleRoughLock::isLockExists(
                SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order1->id
            )
        );
        $this->assertFalse(
            SimpleRoughLock::isLockExists(
                SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order2->id
            )
        );
    }
}
// @codingStandardsIgnoreEnd

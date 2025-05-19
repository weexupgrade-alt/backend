<?php

namespace Tests\Commands\Sys;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Sys\PollAndUpdateTasks;
use App\Console\Commands\Sys\PollTasksConcurrentLockCleanup;
use App\LockableOrder;
use App\OrderItem;
use App\OutboundOrder;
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
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class PollAndUpdateTasksTest extends FeatureTestCase
{
    use MockeryPHPUnitIntegration;

    private PollAndUpdateTasks $command;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        // 初始化命令
        $this->command = new PollAndUpdateTasks();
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
        // 对这个订单加锁
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order->id);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => $order->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        // 创建一个 BackendTask 任务包含这个子任务 且任务已经完成了,且超时了
        factory(BackendTask::class)->create([
            'type' => BTaskOutboundOrdersConfirm::TYPE,
            'status' => BackendTask:: STATUS_PROCESSING,
            'targets' => [
                $order->id => [
                    'id' => $order->id,
                    'type' => $order->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class,
                ],
            ],
            'updated_at' => Carbon::now()->subMinutes(21),
            'created_at' => Carbon::now()->subMinutes(21),
        ]);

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
}

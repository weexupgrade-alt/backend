<?php

namespace Tests\Commands\Sys;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Sys\PollAndCheckOrderInventory;
use App\LockableOrder;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\Notify\NotifyServer;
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

class PollAndCheckOrderInventoryTest extends FeatureTestCase
{
    use MockeryPHPUnitIntegration;

    private $command;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        // 初始化命令
        $this->command = new PollAndCheckOrderInventory();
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


    /**
     * 正常情况， 能够将卡在核算库存状态的订单 继续执行
     * @return void
     */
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

        // 创建一个在核算库存状态的订单， 确认时间超过5分钟
        $order = factory(OutboundOrder::class)->create([
            'state' => LockableOrder::STATE_ACCOUNTING_INVENTORY,
            'confirm_at' => Carbon::now()->subMinutes(6),
            'stock_sufficiency' => null,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
            ]),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => $order->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order->changeState(LockableOrder::STATE_ACCOUNTING_INVENTORY);
        $order->save();

        $this->command->handle();

        $order->refresh();
        $this->assertTrue($order->stock_sufficiency);
    }



    /**
     * 如果有异常， 那么应当发出通知
     * @return void
     */
    public function testHandleWhileError()
    {
        // 模拟一个订单，但这个订单不包含商品，所以无法核算库存，应当会收到通知
        $order = factory(OutboundOrder::class)->create([
            'state' => LockableOrder::STATE_ACCOUNTING_INVENTORY,
            'confirm_at' => Carbon::now()->subMinutes(6),
            'stock_sufficiency' => null,
        ]);

        $order->changeState(LockableOrder::STATE_ACCOUNTING_INVENTORY);
        $order->save();

        $this->command->handle();

        $order->refresh();
        $this->assertNull($order->stock_sufficiency);

        // debug 日志中应当包含 的记录超过5分钟仍未能完成“核算库存”。
        $logPath = storage_path('logs/debug.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("订单 [{$order->orderId}] 超过5分钟仍未能完成“核算库存”。", file_get_contents($logPath));
    }
}

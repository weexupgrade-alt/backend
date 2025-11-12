<?php

namespace Tests\Commands\Manuals;

use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\ScatterImportCommand;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class ScatterImportCommandTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;

        // 清理可能存在的Redis锁，避免在CI环境中出现锁冲突
        SimpleRoughLock::delete(
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING
        );
        SimpleRoughLock::delete(
            SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE
        );

        $containerData = [
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ];

        //构建多个空储位，并初始化数据
        $containers = factory(WarehouseStorage::class, 50)->create($containerData);
    }

    public function tearDown(): void
    {
        // 清理Redis锁，避免影响其他测试
        SimpleRoughLock::delete(
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING
        );
        SimpleRoughLock::delete(
            SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE
        );

        parent::tearDown();
    }

    public function testCheck()
    {
        $data = [
            [
                80000,
                'IL1',
                'barcode',
                '下架',
                10,
            ]
        ];
        $command = new ScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());
        // 商品不存在，校验不通过
        $this->assertFalse($command->check($data));

        // 商品存在，但是仓库不存在，还是校验不通过
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $data[0][2] = $commodity->barcode;
        $data[0][1] = 'fake_warehosue';
        $this->assertFalse($command->check($data));

        // 没有库存，校验不过
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $data[0][1] = 'IL1';
        $data[0][2] = $commodity->barcode;
        $this->assertFalse($command->check($data));


         // 有库存, 但是库存不足，校验不通过
         $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'maxcount' => 1000,
            'is_transport' => false,
            'storage_area' => Warehouse::AREA_RACK,
         ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'box_id' => $box,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $this->assertFalse($command->check($data));

        // 库存足，但是非转运库存不足，校验不通过
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'maxcount' => 1000,
            'is_transport' => true,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'box_id' => $box,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $this->assertFalse($command->check($data));

        // 这回真正库存充足，校验通过
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'maxcount' => 1000,
            'is_transport' => false,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 9,
            'box_id' => $box,
            'mounted_count' => 9,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $this->assertTrue($command->check($data));

        $data[0][4] = "清零";
        $this->assertTrue($command->check($data));
    }


    public function testSave()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $data = [
            [
                80000,
                'IL1',
                $commodity->barCode,
                '上架',
                10,
            ]
        ];

        $command = new ScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());

        $command->save($data);
        // 应该上架成功，库存应该为10, 有一条零星上架记录
        $this->assertEquals(10, $commodity->warehouseMountedCountRealTime(1));
        $inventoryLogs = WarehouseInventoryLog::where(['commodity_id' => $commodity->id])->get();
        $this->assertEquals(1, $inventoryLogs->count());
        $container = $inventoryLogs->first()->container_id;

        // 再次上架
        $command->save($data);
        // 应该上架成功，库存应该为20, 有两条零星上架记录, 此时不用开辟新储位，上架到前一次的储位上
        $this->assertEquals(20, $commodity->warehouseMountedCountRealTime(1));
        $inventoryLogs = WarehouseInventoryLog::where(['commodity_id' => $commodity->id])->get();
        $this->assertEquals(2, $inventoryLogs->count());
        $this->assertEquals($container, $inventoryLogs->first()->container_id);
        $this->assertEquals($container, $inventoryLogs->last()->container_id);

        // 下架
        $data = [
            [
                80000,
                'IL1',
                $commodity->barCode,
                '下架',
                10,
            ]
        ];

        $command->save($data);

        $this->assertEquals(10, $commodity->warehouseMountedCountRealTime(1));
        $this->assertTrue(WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'deduce_quantity' => 10,
            'after_quantity' => 10,
        ])->exists());

        // 测试清零
        $data = [
            [
                80000,
                'IL1',
                $commodity->barCode,
                '下架',
                '清零',
            ]
        ];
        $command->save($data);
        // 此时应当库存为 0
        $this->assertEquals(0, $commodity->warehouseMountedCountRealTime(1));
        $this->assertTrue(WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'before_quantity' => 10,
            'deduce_quantity' => 10,
            'after_quantity' => 0,
        ])->exists());
    }


    public function testSaveWhenSorting()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $data = [
            [
                80000,
                'IL1',
                $commodity->barCode,
                '上架',
                10,
            ]
        ];



        $command = new ScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());

        $command->save($data);
        // 应该上架成功，库存应该为10, 有一条零星上架记录
        $this->assertEquals(10, $commodity->warehouseMountedCountRealTime(1));
        $inventoryLogs = WarehouseInventoryLog::where(['commodity_id' => $commodity->id])->get();
        $this->assertEquals(1, $inventoryLogs->count());
        $container = $inventoryLogs->first()->container_id;


        // 下架
        $data = [
            [
                80000,
                'IL1',
                $commodity->barCode,
                '下架',
                8,
            ]
        ];


        // 构造有货订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        \factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        // 构造有货订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);



        \factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);



        // 构造有货订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        \factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);


        // 构造有货订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        \factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        CommodityWarehouse::where('commodity_id', $commodity->id)->update(['sorting_count' => 8]);


        $command->save($data);

        $this->assertEquals(2, $commodity->warehouseMountedCountRealTime(1));
        $this->assertTrue(WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'before_quantity' => 10,
            'deduce_quantity' => 8,
            'after_quantity' => 2,
        ])->exists());
    }
}

// @codingStandardsIgnoreStart

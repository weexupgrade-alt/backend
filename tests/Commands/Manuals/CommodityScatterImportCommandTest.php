<?php

namespace Tests\Commands\Manuals;

use App\BulkWarehouseStorage;
use App\Commodity;
use App\Console\Commands\Manuals\CommodityScatterImportCommand;
use App\InventoryLog;
use App\WarehouseStorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

class CommodityScatterImportCommandTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;

        $containerData = [
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ];

        //构建多个空储位，并初始化数据
        $containers = factory(BulkWarehouseStorage::class, 50)->create($containerData);
    }

    public function testCheck()
    {
        // 数据格式：客户id  条码    sku 数量  储位  区域  类型 仓库
        $data = [
            [
                80000,
                'BARCODE001',
                'SKU001',
                2,
                1,
                'rack',
                '下架',
                1
            ]
        ];
        $command = new CommodityScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());
        // 商品不存在，校验不通过
        $this->assertFalse($command->check($data));

        // 商品存在, 没有库存，校验不过
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE001',
            'SKU' => 'SKU001',
        ]);
        $this->assertFalse($command->check($data));

        // 有库存, 但是库存不足，校验不通过
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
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
        $data[0][4] = $container->container_id;
        $this->assertFalse($command->check($data));

        // 这回真正库存充足，校验通过
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $this->assertTrue($command->check($data));
    }

    public function testSave()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE001',
            'SKU' => 'SKU001',
        ]);
        $data = [
            [
                80000,
                'BARCODE001',
                'SKU001',
                10,
                1,
                'rack',
                '上架',
                1
            ]
        ];
        $command = new CommodityScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());

        $command->save($data);
        // 应该上架成功，库存应该为10, 有一条零星上架记录
        $this->assertEquals(10, $commodity->totalCountByWarehouse(1));
        $inventoryLogs = WarehouseInventoryLog::where([
            'add_quantity' => 10,
            'commodity_id' => $commodity->id,
            'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
        ])->get();
        $this->assertEquals(1, $inventoryLogs->count());


        // 下架
        $data = [
            [
                80000,
                'BARCODE001',
                'SKU001',
                10,
                $inventoryLogs->first()->container_id,
                'rack',
                '下架',
                1
            ]
        ];
        $command->save($data);
        // 下架10个，还剩0个
        $this->assertEquals(0, $commodity->totalCountByWarehouse(1));
        $inventoryLogs = WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'deduce_quantity' => 10,
            'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
        ])->get();
        $this->assertEquals(1, $inventoryLogs->count());

        // 断言储位释放
        $container = WarehouseStorage::where([
            'container_id' => $inventoryLogs->first()->container,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ])->first();
        $this->assertNull($container->commodity_id);
    }
}

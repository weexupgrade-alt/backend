<?php

namespace Tests\Commands\Manuals;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Console\Commands\BulkScatterImportCommand;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

class BulkScatterImportCommandTest extends FeatureTestCase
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
        $data = [
            [
                80000,
                'IL1',
                'barcode',
                '下架',
                10,
            ]
        ];
        $command = new BulkScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());
        // 商品不存在，校验不通过
        $this->assertFalse($command->check($data));

        // 商品存在，但是仓库不存在，还是校验不通过
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $data[0][2] = $bulkCommodity->barcode;
        $data[0][1] = 'fake_warehosue';
        $this->assertFalse($command->check($data));

        // 没有库存，校验不过
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $data[0][1] = 'IL1';
        $data[0][2] = $bulkCommodity->barcode;
        $this->assertFalse($command->check($data));

        // 有库存, 但是库存不足，校验不通过
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'source' => BulkWarehouseStorage::SOURCE_FROM_COMMODITY,
            'user_id' => $this->user->id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'container_id' => $bulkWarehouseStorage->container_id,
        ]);
        $this->assertFalse($command->check($data));

        // 库存足，但是非转运库存不足，校验不通过
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'type' => BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK,
            'user_id' => $this->user->id,
            'is_transport' => true,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 100,
        ]);
        $this->assertFalse($command->check($data));

        // 这回真正库存充足，校验通过
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'source' => BulkWarehouseStorage::SOURCE_FROM_COMMODITY,
            'user_id' => $this->user->id,
            'is_transport' => false,
            'commodity_id' => $bulkCommodity->id
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 9,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => 1,
            'put_on_at' => now(),
            'released_at' => null,
        ]);
        $this->assertTrue($command->check($data));

        $data[0][4] = "清零";
        $this->assertTrue($command->check($data));
    }


    public function testSave()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $data = [
            [
                80000,
                'IL1',
                $bulkCommodity->barCode,
                '上架',
                10,
            ]
        ];

        $command = new BulkScatterImportCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $property->setValue($command, new ConsoleOutput());

        $command->save($data);
        // 应该上架成功，库存应该为10, 有一条零星上架记录
        $this->assertEquals(10, $bulkCommodity->warehouseMountedCountRealTime(1));
        $inventoryLogs = BulkWarehouseInventoryLog::where(['commodity_id' => $bulkCommodity->id])->get();
        $this->assertEquals(1, $inventoryLogs->count());
        $container = $inventoryLogs->first()->container_id;

        // 再次上架
        $command->save($data);
        // 应该上架成功，库存应该为20, 有两条零星上架记录, 此时不用开辟新储位，上架到前一次的储位上
        $this->assertEquals(20, $bulkCommodity->warehouseMountedCountRealTime(1));
        $inventoryLogs = BulkWarehouseInventoryLog::where(['commodity_id' => $bulkCommodity->id])->get();
        $this->assertEquals(2, $inventoryLogs->count());
        $this->assertEquals($container, $inventoryLogs->first()->container_id);
        $this->assertEquals($container, $inventoryLogs->last()->container_id);

        // 下架
        $data = [
            [
                80000,
                'IL1',
                $bulkCommodity->barCode,
                '下架',
                10,
            ]
        ];
        $command->save($data);
        // 下架10个，还剩10个
        $this->assertEquals(10, $bulkCommodity->warehouseMountedCountRealTime(1));
        $this->assertTrue(BulkWarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodity->id,
            'deduce_quantity' => 10,
            'after_quantity' => 10,
        ])->exists());

        // 测试清零
        $data = [
            [
                80000,
                'IL1',
                $bulkCommodity->barCode,
                '下架',
                '清零',
            ]
        ];
        $command->save($data);
        // 此时应当库存为 0
        $this->assertEquals(0, $bulkCommodity->warehouseMountedCountRealTime(1));
        $this->assertTrue(BulkWarehouseInventoryLog::where([
            'commodity_id' => $bulkCommodity->id,
            'before_quantity' => 10,
            'deduce_quantity' => 10,
            'after_quantity' => 0,
        ])->exists());
    }
}

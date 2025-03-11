<?php

namespace Tests\Commands\Manuals;

use App\Commodity;
use App\CommodityDiscard;
use App\CommodityWarehouse;
use App\Console\Commands\BulkScatterImportCommand;
use App\Console\Commands\Manuals\Empty\EmptyCommodityStorage;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\Mock;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Tests\FeatureTestCase;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;

class EmptyCommodityStorageTest extends FeatureTestCase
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
    }

    /**
     * @group testEmptyBacklogAndTask
     * @return void
     */
    public function testEmptyBacklogAndTask()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 大宗储位表
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 大宗箱子表
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 大宗箱子物品表
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 40,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);

        //弃置
        $commodityDiscard = factory(CommodityDiscard::class)->create([
            'state' => 0,
            'commodity_id'=>$commodity->id,
            'warehouse_id' => 1,
            'user_id'=>$commodity->user_id,
            'count' => 10,
        ]);
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id'=>$commodityDiscard->id
        ]);


        //零星下架
        $task = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
        ]);
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
            'source_id'=>$task->id
        ]);

        //跨区转移
        $task = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
        ]);
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
        ]);

        //同区转移只生成 task
        factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
        ]);

        $artisan = new EmptyCommodityStorage();
        $this->setCommandOutput($artisan);
        $this->setCommandInput($artisan,0);
        $artisan->setLaravel(app());
        $artisan->run(new ArrayInput(['--save' => 0]), new ConsoleOutput());
    }

    /**
     * 设置命令的output属性
     *
     * @param EmptyCommodityStorage $command
     * @return void
     */
    private function setCommandOutput(EmptyCommodityStorage $command): void
    {
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new OutputStyle(
            new ArrayInput([]),
            new ConsoleOutput()
        );

        $property->setValue($command, $output);
    }

    private function setCommandInput(EmptyCommodityStorage $command,$save=0): void
    {
        $reflector = new \ReflectionClass($command);
        $inputProperty = $reflector->getProperty('input');
        $inputProperty->setAccessible(true);

        $input = new ArrayInput([
            '--save' => $save, // 设置选项值
        ]);

        $inputProperty->setValue($command, $input);
    }
}

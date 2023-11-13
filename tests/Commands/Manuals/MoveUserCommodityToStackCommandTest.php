<?php

namespace Tests\Commands\Manuals;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WeightConverter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class MoveUserCommodityToStackCommandTest extends FeatureTestCase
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
     * 测试当用户有商品在转移中，应当能检测出来，退出状态码为1
     */
    public function testCheckWithTransfer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            'source_id' => $commodity->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 100,
            'user_id' => 80000,
        ]);
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=1 --to_stack_container_id=100 --move=true';
        $this->artisan($command)->assertFailed()->assertExitCode(1);
    }

    /**
     * 测试有未完成的下架任务时，应当能检测出来，退出状态为1
     */
    public function testCheckWithBacklog()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        WarehousesStorageCommoditiesBacklog::withoutEvents(function () use ($commodity) {
            factory(WarehousesStorageCommoditiesBacklog::class)->create([
                'id' => 100,
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
            ]);
        });
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=1 --to_stack_container_id=100 --move=true';
        $this->artisan($command)->assertFailed()->assertExitCode(1);
    }


    public function testCheckWithContainerNotEmpty()
    {
        $warehouseId = 1;
        // 因为 TestingSeeder 中 ， 51-100 的储位才是密集区的，所以这里实际上会检测出，找不到空闲储位，退出状态码为1
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=1 --to_stack_container_id=100';
        $this->artisan($command)->assertFailed()->assertExitCode(1);

        // 当密集区储位范围在 51 - 100 时，是符合的，都是空储位，所以运行会成功
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=51 --to_stack_container_id=100';
        $this->artisan($command)->assertSuccessful();
    }

    public function testHandle()
    {
        $commodities = factory(Commodity::class, 10)->create([
            'user_id' => $this->user->id,
        ]);
        $oldDatas = [];
        $warehouseId = 1;
        foreach ($commodities as $commodity) {
            $container = $this->prepareData($commodity);
            $oldDatas[$commodity->id] = [
                'container' => $container,
                'mounted_count' => $container->getTotalMountedCountAttribute(),
            ];
        }
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=51 --to_stack_container_id=100 --move=true';
        $this->artisan($command)->assertSuccessful();
        // 遍历 olddata ，检测是否都转移到了密集区
        foreach ($oldDatas as $commodityId => $oldData) {
            // 断言原储位已经释放了
            $oldContainer = $oldData['container'];
            $oldContainer->refresh();
            $this->assertEquals($oldContainer->maxcount, 0);
            $this->assertEquals($oldContainer->commodity_id, null);
            $this->assertEquals($oldContainer->take_batch_id, null);
            $this->assertEquals($oldContainer->take_batch_time, null);
            $this->assertEquals($oldContainer->getTotalMountedCountAttribute(), 0);

            // 断言密集区储位的库存等于原流通区的库存，即库存转移到了密集区了
            $stackContainer = WarehousesStorage::where([
                'storage_area' => Warehouse::AREA_STACK,
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodityId,
            ])->first();
            $this->assertEquals($oldData['mounted_count'], $stackContainer->getTotalMountedCountAttribute());

            // 断言发货区域改为了密集区
            $this->assertEquals(Commodity::getOutboundAreaStatic($commodityId, $warehouseId), Warehouse::AREA_STACK);
        }
    }

    /**
     * @param $commodity
     * @param $order
     */
    public function prepareData($commodity)
    {
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $commodity->id,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => $this->faker->numberBetween(1, 100),
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        return $container;
    }
}

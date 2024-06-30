<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use Tests\FeatureTestCase;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use App\Models\WarehouseStorageRobotTask;
use Illuminate\Foundation\Testing\WithFaker;
use App\Services\Inventory\StockTakeManager\RobotTransferStockTakeManager;

class RobotTransferStockTakeManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试获取正确的 Manager
     * @group Robots
     */
    public function testGetRobotTransferManagerSuccess()
    {
        $class = WarehouseEntriesStocktake::getRobotStockTakeManager(WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER);
        $this->assertEquals(RobotTransferStockTakeManager::class, $class);
    }
    /**
     * 测试传入错误的 souceId
     * @group Robots
     */
    public function testGetRobotTaskFailWithException()
    {
        $this->expectExceptionMessage('未找到对应的机器人补货任务');
        new RobotTransferStockTakeManager([], WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER, 1, 1);
    }
    /**
     * 测试传入多个补货商品
     * @group Robots
     */
    public function testValidateDataFailWithException()
    {
        $userId = 80000;
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $robotTask = factory(WarehouseStorageRobotTask::class)->create([]);
        $manager = new RobotTransferStockTakeManager(
            [
                [
                    'id' => $commodity1->id,
                    'bin_id' => $this->faker->randomNumber(),
                    'count' => 1,
                    'unqualified_count' => 0,
                ],
                [
                    'id' => $commodity2->id,
                    'bin_id' => $this->faker->randomNumber(),
                    'count' => 1,
                    'unqualified_count' => 0,
                ]
            ],
            WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER,
            $robotTask->id,
            1
        );
        $this->expectExceptionMessage('存在多个补货商品，请检查');
        $manager->validateData();
    }
    /**
     * 测试创建时储位不存在
     * @group Robots
     */
    public function testStockTakeBeforeNullStorageFailWithException()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $robotTask = factory(WarehouseStorageRobotTask::class)->create([]);
        $manager = new RobotTransferStockTakeManager(
            [
                [
                    'id' => $commodity->id,
                    'bin_id' => $this->faker->randomNumber(),
                    'count' => 1,
                    'unqualified_count' => 0,
                ]
            ],
            WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER,
            $robotTask->id,
            1
        );
        $this->expectExceptionMessage('储位不存在');
        $manager->stockTakeBefore();
    }
    /**
     * 测试创建时储位已满
     * @group Robots
     */
    public function testStockTakeBeforeFullStorageFailWithException()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $robotTask = factory(WarehouseStorageRobotTask::class)->create([]);
        // 构建储位信息
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
        ]);
        $manager = new RobotTransferStockTakeManager(
            [
                [
                    'id' => $commodity->id,
                    'bin_id' => $this->faker->randomNumber(),
                    'count' => 1,
                    'unqualified_count' => 0,
                ]
            ],
            WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER,
            $robotTask->id,
            1
        );
        $this->expectExceptionMessage('储位已满');
        $manager->stockTakeBefore();
    }
}

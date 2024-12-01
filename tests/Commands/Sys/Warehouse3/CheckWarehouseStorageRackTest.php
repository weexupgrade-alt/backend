<?php

namespace Tests\Commands\Sys\Warehouse3;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CheckWarehouseStorageRackTest extends FeatureTestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
    }


    /**
     * 测试： 小包商品占据多个流通区储位，应当能检测出来
     */
    public function testRackContainerWithMultiCommodity()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehouseStorage::class, 2)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("占用流通区储位数量: 2 产品ID: {$commodity->id} 仓库ID: 1", file_get_contents($logPath));
    }

    /**
     * 测试： 大宗产品占据多个流通区储位，应当能检测出来
     * @group testRackContainerWithMultiBulkCommodity
     */
    public function testRackContainerWithMultiBulkCommodity()
    {
        $bulk = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class, 2)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
            'release_at'=>null,
        ]);
        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("占用流通区储位数量: 2 产品ID: {$bulk->id} 仓库ID: 1", file_get_contents($logPath));
    }

    /**
     * 测试：小包 如果有多个相同的储位，且放了不同的商品，应当能检测出来
     */
    public function testStorageWithMultiCommodity()
    {
        $commodities = factory(Commodity::class, 2)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodities->first(),
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
            'container_id' => 100,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodities->last(),
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
            'container_id' => 100,
        ]);
        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("占用数量: 2 储位序号: {$container->container_id} 仓库ID: 1 区域：rack", file_get_contents($logPath));
    }


    /**
     * 测试：大宗 如果有多个相同的储位，且放了不同的商品，应当能检测出来
     */
    public function testBulkStorageWithMultiCommodity()
    {
        $bulks = factory(Commodity::class, 2)->create([
            'user_id' => $this->user->id,
        ]);
        $containerId = $this->faker->randomNumber();
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulks->first(),
            'container_id' => $containerId,
            'maxcount' => 1000,
            'is_transport' => false,
            'release_at'=>null,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulks->last(),
            'container_id' => $containerId,
            'maxcount' => 1000,
            'is_transport' => false,
            'release_at'=>null,
        ]);

        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("占用数量: 2 储位序号: {$container->container_id} 仓库ID: 1 区域：rack", file_get_contents($logPath));
    }

    /**
     * 小包：测试发货区域 和 占据储位不一致的情况
     */
    public function testStorageAreaDiff()
    {
        $commodities = factory(Commodity::class, 2)->create([
            'user_id' => $this->user->id,
        ]);

        // 第一种情况：发货区域是stack，但是占据的储位是rack，应当能检测出来
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodities->first(),
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
            'container_id' => 100
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodities->first(),
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        // 第二种情况：发货区域是rack，但是占据的储位是stack，应当能检测出来
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodities->last(),
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 1000,
            'is_transport' => false,
            'container_id' => 101
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodities->last(),
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("发货区域为流通区，无流通区储位但有密集区储位占用 1. 产品ID: {$commodities->last()->id} 仓库ID: 1 区域：stack", file_get_contents($logPath));
        $this->assertStringContainsString("发货区域为密集区，无密集区储位但有流通区储位占用 1. 产品ID: {$commodities->first()->id} 仓库ID: 1 区域：rack", file_get_contents($logPath));
    }


    /**
     * 大宗：测试发货区域 和 占据储位不一致的情况
     */
    public function testBulkStorageAreaDiff()
    {
        $commodities = factory(Commodity::class, 2)->create([
            'user_id' => $this->user->id,
        ]);

        // 第一种情况：发货区域是stack，但是占据的储位是rack，应当能检测出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodities->first(),
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
            'release_at'=>null,
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodities->first(),
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        // 第二种情况：发货区域是rack，但是占据的储位是stack，应当能检测出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $commodities->last(),
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
            'release_at'=>null,
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodities->last(),
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("发货区域为流通区，无流通区储位但有密集区储位占用 1. 产品ID: {$commodities->last()->id} 仓库ID: 1 区域：stack", file_get_contents($logPath));
        $this->assertStringContainsString("发货区域为密集区，无密集区储位但有流通区储位占用 1. 产品ID: {$commodities->first()->id} 仓库ID: 1 区域：rack", file_get_contents($logPath));
    }
}

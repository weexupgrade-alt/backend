<?php

namespace Tests\Commands\Sys\Warehouse3;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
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
            'release_at' => null,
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
            'release_at' => null,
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
            'release_at' => null,
        ]);

        $this->artisan("sys:check-warehouse-storage-rack");
        $logPath = storage_path('logs/check-warehouse-storage-rack.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("占用数量: 2 储位序号: {$container->container_id} 仓库ID: 1 区域：rack", file_get_contents($logPath));
    }

}

// @codingStandardsIgnoreEnd

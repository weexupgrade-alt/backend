<?php

namespace Tests\Commands\Sys\Warehouse3;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CheckWarehouseStorageCommodityTest extends FeatureTestCase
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
     * 测试：小包如果如果1个储位中，放了多个商品，应当能检测出来
     */
    public function testStorageWithMultiCommodity()
    {
        $commodities = factory(Commodity::class, 2)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodities->first(),
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch1 = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => 80000,
            'commodity_id' => $commodities->first(),
            'container_id' => $container->container_id,
            'warehouse_id' => $container->warehouse_id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $batch2 = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => 80000,
            'commodity_id' => $commodities->last(),
            'container_id' => $container->container_id,
            'warehouse_id' => $container->warehouse_id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $this->artisan("sys:check-warehouse3-storage-commodity");
        $logPath = storage_path('logs/check-warehouse3-storage-commodity.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("1. 储位序号: {$container->container_id} 区域: {$container->storage_area} 仓库ID: {$container->warehouse_id} 储位表有商品ID: {$container->commodity_id} 批次表有商品ID: {$batch1->commodity_id},{$batch2->commodity_id}", file_get_contents($logPath));
    }


    /**
     * 测试：大宗如果如果1个储位中，放了多个商品，应当能检测出来
     */
    public function testBulkStorageWithMultiCommodity()
    {
        $bulks = factory(BulkCommodity::class, 2)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulks->first(),
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $container,
        ]);
        $batchAttribute = [
            'box_id' => $box,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'put_on_at' => now(),
            'released_at' => null,
        ];
        $batch1 = factory(BulkStorageBoxItem::class)->create(array_merge([
            'commodity_id' => $bulks->first()
        ], $batchAttribute));

        $batch2 = factory(BulkStorageBoxItem::class)->create(array_merge([
            'commodity_id' => $bulks->last()
        ], $batchAttribute));
        ;

        $this->artisan("sys:check-warehouse3-storage-commodity");
        $logPath = storage_path('logs/check-warehouse3-storage-commodity.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("1. 储位序号: {$container->container_id} 区域: {$container->storage_area} 仓库ID: {$container->warehouse_id} 储位表有商品ID: {$container->commodity_id} 批次表有商品ID: {$batch1->commodity_id},{$batch2->commodity_id}", file_get_contents($logPath));
    }
}

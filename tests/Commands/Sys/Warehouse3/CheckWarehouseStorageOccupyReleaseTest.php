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
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CheckWarehouseStorageOccupyReleaseTest extends FeatureTestCase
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
     * 测试： 小包产品，如果还有批次数据，但是储位已经释放，应当能检测出来
     */
    public function testBatchWithoutContainer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => null, // 假设该储位已经释放，没有占据商品
            'warehouse_id' => 1,
            'release_at' => now(),
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $this->artisan("manuals:warehouse3:check-warehouses-storage-occupy-release")
            ->expectsOutput("商品ID：{$commodity->id}；在批次表中有库存数据，批次id：{$batch->id}；但是没有占据储位！请检查");
    }

    /**
     * 测试： 大宗产品，如果还有批次数据，但是储位已经释放，应当能检测出来
     */
    public function testlBulkBatchWithoutContainer()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => null , // 假设该储位已经释放，没有占据商品
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $item = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'put_on_at' => now(),
            'released_at' => null,
        ]);


        $this->artisan("manuals:warehouse3:check-warehouses-storage-occupy-release")
            ->expectsOutput("商品ID：{$commodity->id}；在批次表中有库存数据，批次id：{$item->id}；但是没有占据储位！请检查");
    }


    /**
     * @return void
     * 测试： 小包产品，如果有占据储位，但已经没有批次数据，应当能检测出来
     */
    public function testContainerWithoutBatch()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $output = "商品ID：{$commodity->id}；在储位：{$container->id}；中占据了储位，但是没有查询的还有库存的批次数据！请检查";
        $this->artisan("manuals:warehouse3:check-warehouses-storage-occupy-release")
            ->expectsOutput($output);
    }


    /**
     * @return void
     * 测试： 大宗产品，如果有占据储位，但已经没有批次数据，应当能检测出来
     */
    public function testBulkContainerWithoutBatch()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $commodity,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $output = "商品ID：{$commodity->id}；在储位：{$container->id}；中占据了储位，但是没有查询的还有库存的批次数据！请检查";
        $this->artisan("manuals:warehouse3:check-warehouses-storage-occupy-release")
            ->expectsOutput($output);
    }
}

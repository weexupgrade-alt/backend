<?php

namespace Tests\Feature\Home;

use App\Commodity;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 测试查看批次信息
     */
    public function testBatch()
    {
        $user = User::find(80000);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id
                ]);
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        for ($i = 0; $i < 10; $i++) {
            factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'warehouse_id' => $container->warehouse_id,
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'mounted_count' => $this->faker->randomDigitNotNull(),
                'box_id' => $storageBox1->id,
            ]);
        }

        $resp = $this->signIn($user)->get(route('home.warehouse-commodities.batch', ['id' => $commodity->id]))
                ->assertStatus(200)->json('data.data');
        $sortedMountedCounts = $mountedCounts = array_column($resp, 'mounted_count');
        rsort($sortedMountedCounts);
        // 断言返回的数据是根据 mounted_count 逆序排序的
        $this->assertEquals($sortedMountedCounts, $mountedCounts);
    }
}

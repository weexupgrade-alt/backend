<?php

namespace Commands\Ones\Warehouse3;

use App\Commodity;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CommodityRemAreaTest extends FeatureTestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandleSuccess()
    {
        $commoditys = factory(Commodity::class, 10)->create([
            'user_id' => $this->user->id,
            'state' => 'enabled',
        ]);
        foreach ($commoditys as $commodity) {
            factory(WarehouseCommoditiesArea::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                "created_at" => null,
                "updated_at" => null,
            ]);
        }
        $this->artisan('ones:commodity_rem:area --save=1');
        $count = WarehouseCommoditiesArea::query()->count("*");
        $this->assertEquals(0, $count);
    }

    public function testHandleFail()
    {
        //时间不符合
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'state' => 'enabled',
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            "created_at" => "2023-10-22 20:00:00",
        ]);
        $this->artisan('ones:commodity_rem:area --save=1');
        $count = WarehouseCommoditiesArea::query()->count("*");
        $this->assertEquals(1, $count);

        //有储位
        $commodity = factory(Commodity::class,)->create([
            'user_id' => $this->user->id,
            'state' => 'enabled',
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehousesStorage::class)->create([
            'warehouse_id' => $commodity->id,
            'commodity_id' => 1,
        ]);
        $this->artisan('ones:commodity_rem:area --save=1');
        $count = WarehouseCommoditiesArea::query()->count("*");
        $this->assertEquals(2, $count);

        //有任务
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'state' => 'enabled',
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => $commodity->id,
            'commodity_id' => 1,
        ]);
        $this->artisan('ones:commodity_rem:area --save=1');
        $count = WarehouseCommoditiesArea::query()->count("*");
        $this->assertEquals(3, $count);

        //有库存方案
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'state' => 'enabled',
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => $commodity->id,
            'commodity_id' => 1,
        ]);
        factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'warehouse_id' => $commodity->id,
            'commodity_id' => 1,
            'container_id' => $container->container_id,
            'warehouses_storages_id' => $container->id,
        ]);
        $this->artisan('ones:commodity_rem:area --save=1');
        $count = WarehouseCommoditiesArea::query()->count("*");
        $this->assertEquals(4, $count);
    }
}

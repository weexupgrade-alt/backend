<?php

namespace Ones\Warehouse3;

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class InitStorageAreaFieldTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->artisan('migrate');
    }

    /**
     * @test
     * @group test-commands-ones-warehouse3-init-storage-area-field
     * @return void
     */
    public function testHandle()
    {
        $commodity = factory(Commodity::class)->create();
        // 模拟一个批次数据
        $storage = factory(WarehousesStorage::class)->create([
            'container_id' => 9999999,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageCommodity = factory(WarehousesStorageCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'put_on_at' => now(),
            'mounted_count' => 100,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $this->artisan('ones:warehouse3:init-storage-area-field');
        $storageCommodity->refresh();
        $this->assertEquals(Warehouse::AREA_RACK, $storageCommodity->storage_area);
//        $this->assertEquals($storageCommodity->id, $storage->take_batch_id);
//        $this->assertEquals($storageCommodity->put_on_at, $storage->take_batch_time);
    }
}

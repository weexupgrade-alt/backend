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

class InitWarehouseStorageTakeBatchTest extends TestCase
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
     * @group test-commands-ones-warehouse3-init-warehouse-storage-take-batch
     * @return void
     */
    public function testHandle()
    {
        $commodity = factory(Commodity::class)->create();
        // 模拟一个批次数据
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $storageCommodity = factory(WarehousesStorageCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'put_on_at' => now(),
            'mounted_count' => 100,
            'warehouse_id' => 1,
        ]);
        $this->artisan('ones:warehouse3:init-warehouse-storage-take-batch');
        $storage->refresh();
        $this->assertEquals($storageCommodity->id, $storage->take_batch_id);
        $this->assertEquals($storageCommodity->put_on_at, $storage->take_batch_time);
    }
}

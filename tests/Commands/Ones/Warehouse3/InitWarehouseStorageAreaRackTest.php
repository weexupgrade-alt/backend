<?php

namespace Ones\Warehouse3;

use App\Warehouse;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class InitWarehouseStorageAreaRackTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * @test
     * @group test-commands-ones-warehouse3-init-warehouse-storage-area-rack
     * @return void
     */
    public function testHandle()
    {
        $this->artisan('ones:warehouse3:init-warehouse-storage-area-rack');
        $model = WarehousesStorage::query()->where('storage_area', Warehouse::AREA_STACK)->exists();
        $this->assertEmpty($model);
    }
}

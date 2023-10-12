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
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                    'name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                    'name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                    'name' => 'CHARGE_NAME_BUSY_SEASON',
                ]
            ]);
        });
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

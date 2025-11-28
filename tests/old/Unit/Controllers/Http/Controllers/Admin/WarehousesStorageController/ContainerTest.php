<?php

namespace Http\Controllers\Admin\WarehousesStorageController;

use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class ContainerTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * @test
     * @group test-get-container-data-ok
     * @return void
     */
    public function testGetContainerData()
    {
        $url = route('admin.warehouse-storage.container');
        // 整理请求数据
        $warehouseStorage = WarehouseStorage::query()->first();
        $requestData = [
            'container_id' => $warehouseStorage->container_id,
            'warehouse_id' => $warehouseStorage->warehouse_id,
            'storage_area' => $warehouseStorage->storage_area,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals($warehouseStorage->container_id, $content['data']['container_id']);
        $this->assertEquals($warehouseStorage->storage_area, $content['data']['storage_area']);
    }
}

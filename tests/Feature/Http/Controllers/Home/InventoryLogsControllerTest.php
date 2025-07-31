<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\InventoryLog;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/InventoryLogsController.php
 */
class InventoryLogsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    public function testIndex()
    {
        // 主要为了确保，切换新表，也能正常读取数据
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000
        ]);
        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $container = WarehouseStorage::query()->find($log->container_id);

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'testSku',
            'state' => 'enabled',
        ]);

        $log1 = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity1->id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'container_id' => $container->id,
        ]);

        $response =  $this
            ->json('GET', 'home/inventory-logs', [
                'queryUserId' => 80000,
                'multiSkuOrBarCode' => $commodity->barCode,
            ]);
        // 获取结果
        $response->assertStatus(200);
        $response->assertSee($log->id);

        $response =  $this
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => intval($container->container_id),
                'queryUserId' => 80000,
                'multiSkuOrBarCode' => $commodity->barCode . ',' . $commodity->SKU,
            ]));

        $response->assertSee($log->id);

        $response =  $this
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => $container->container_id,
                'queryUserId' => 80000,
                'multiSkuOrBarCode' => $commodity1->barCode . ',' . $commodity1->SKU,
            ]));

        $response->assertSee($log1->id);
    }
}

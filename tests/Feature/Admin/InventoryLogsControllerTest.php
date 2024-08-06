<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\InventoryLog;
use App\User;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class InventoryLogsControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
    }

    /**
     * 测试小包出入库日志列表
     */
    public function testInventoryLog()
    {
        // 主要为了确保，切换新表，也能正常读取数据
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'rem',
            'state' => 'enabled',
        ]);
        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $container = WarehousesStorage::query()->find($log->container_id);

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'testSku',
            'state' => 'enabled',
        ]);

        $log1 = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity1->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'container_id' => $container->id,
        ]);

        $response =  $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => intval($container->container_id),
                'queryUserId' => $log->user_id,
                'multiSkuOrBarCode' => $commodity->barCode . ',' . $commodity->SKU,
            ]));

        $response->assertSee($log->id);

        $response =  $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'containerId' => $container->container_id,
                'queryUserId' => $log1->user_id,
                'multiSkuOrBarCode' => $commodity1->barCode . ',' . $commodity1->SKU,
            ]));

        $response->assertSee($log1->id);
    }
}

<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\InventoryLog;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Tests\FeatureTestCase;

class InventoryLogsControllerTest extends FeatureTestCase
{
    public function testIndexSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE001',
            'state' => 'enabled',
        ]);

        $log = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
            ]));

        $content = json_decode($response->content(), true);
        $result = $content['data']['data'];
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $result[0]['container_type']);
        $response->assertSee($log->id);
    }

    /**
     * 正常来说，只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 今天的日志，能看到
        $logToday = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        // 之前的日志，应当看不到
        $logAgo = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($logToday->id)
            ->assertDontSee($logAgo->id);
    }


    /**
     * SKU 筛选， 不受三个月的限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 今天的日志，能看到
        $logToday = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        // 之前的日志，应当也能看到
        $logAgo = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)
            ->get(route('home.inventory-logs.index', [
                'warehouseId' => 1,
                'multiSkuOrBarCode' => $commodity->barCode,
            ]));
        $response->assertSee($logToday->id)
            ->assertSee($logAgo->id);
    }
}

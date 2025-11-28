<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryLog;
use App\WarehouseInventoryLog;
use Tests\FeatureTestCase;

class InventoryLogsControllerTest extends FeatureTestCase
{
    /**
     * host 端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $logToday = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => $commodity->user_id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $logAgo = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => $commodity->user_id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
            ]));

        $response->assertSee((string)$logToday->id)
            ->assertDontSee((string)$logAgo->id);
    }

    /**
     * host 端 SKU 筛选不再只看三个月
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE-SKU-1',
        ]);

        $logToday = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => $commodity->user_id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);

        $logAgo = factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => $commodity->user_id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.inventory-logs.index', [
                'warehouseId' => 1,
                'multiSkuOrBarCode' => $commodity->barCode,
            ]));

        $response->assertSee((string)$logToday->id)
            ->assertSee((string)$logAgo->id);
    }
}

<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\Commodity;
use App\WarehouseStorageBoxCommodity;
use Tests\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class GetCommodityBatchTest extends UnitTestCase
{
    public function testBaseGetCommodityBatch()
    {
        $url = 'admin.warehouse-storage.get-commodity-batch';

        $commodity = factory(Commodity::class)->create();

        // 创建批次
        $batchs = factory(WarehouseStorageBoxCommodity::class, 5)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
        ]);

        $response = $this->adminSignIn()->get(route($url, [
            'barCode' => $commodity->barCode,
            'warehouseId' => 1,
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(5, $content['data']);
    }
}
// @codingStandardsIgnoreEnd

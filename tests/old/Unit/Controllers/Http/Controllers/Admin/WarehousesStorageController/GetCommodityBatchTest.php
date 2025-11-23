<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\Commodity;
use App\InboundOrder;
use App\InventoryLog;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class GetCommodityBatchTest extends UnitTestCase
{
    public function testBaseGetCommodityBatch()
    {
        $url = 'admin.warehouse-storage.get-commodity-batch';

        $commodity = factory(Commodity::class)->create();

        $inbound1 = factory(InboundOrder::class)->create();
        $batch1 = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'source_id' => $inbound1->id,
        ]);

        $returnOrder = factory(ReturnOrder::class)->create();
        $batch2 = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'source' => InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            'source_id' => $returnOrder->id,
        ]);

        $returnPlanOrder = factory(ReturnPlanEntry::class)->create();
        $batch3 = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            'source_id' => $returnPlanOrder->id,
        ]);

        $response = $this->adminSignIn()->get(route($url, [
            'barCode' => $commodity->barCode,
            'warehouse_id' => 1,
        ]));
        $content = $response->json();
        $response->assertOk();
        $this->assertCount(3, $content['data']);
        foreach ($content['data'] as $item) {
            if ($item['id'] == $batch1->id) {
                $this->assertEquals($inbound1->id, $item['source_id']);
                $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $item['source']);
                $this->assertEquals($inbound1->entryId, $item['sourceOrderId']);
            } else if ($item['id'] == $batch2->id) {
                $this->assertEquals($returnOrder->id, $item['source_id']);
                $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_ORDER, $item['source']);
                $this->assertEquals($returnOrder->orderId, $item['sourceOrderId']);
            } else if ($item['id'] == $batch3->id) {
                $this->assertEquals($returnPlanOrder->id, $item['source_id']);
                $this->assertEquals(WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY, $item['source']);
                $this->assertEquals($returnPlanOrder->entryId, $item['sourceOrderId']);
            }
        }
    }
}
// @codingStandardsIgnoreEnd

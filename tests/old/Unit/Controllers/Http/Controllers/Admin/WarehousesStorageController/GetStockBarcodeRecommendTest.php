<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class GetStockBarcodeRecommendTest extends UnitTestCase
{
    public function testBaseGetStockBarcodeRecommend()
    {
        $url = 'admin.warehouse-storage.get-stock-barcode-recommend';

        // 创建一个产品数据
        /** @var Commodity $commodity */
        $commodity = factory(Commodity::class)->create();
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);

        // 先整理一些头程清点数据
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source_id' => $inboundOrder->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 5,
            'put_item_count' => 0,
            'stocktake_id' => $stockTake->id,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 10,
            'put_item_count' => 0,
            'stocktake_id' => $stockTake->id,
        ]);

        // 请求接口拿下数据看看
        $response = $this->adminSignIn()->get(route($url, [
            'entryId' => $inboundOrder->entryId,
            'barCode' => $commodity->barCode,
            'warehouseId' => 1,
        ]));
        $response->assertOk();
        $response->assertJson([
            'message' => '操作成功',
        ]);
        $content = $response->json();
        $this->assertEquals(15, $content['data']['commodityCount']);
        $this->assertEquals(2, $content['data']['total']);
    }
}
// @codingStandardsIgnoreEnd

<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Warehouse;
use App\WarehouseStorage;
use Tests\Unit\UnitTestCase;

class ShelvesStorageLargeVolumeInfoTest extends UnitTestCase
{

    /**
     * 通过清点单来获取推荐储位
     * @test
     * @group warehouse-entries-shelves-storage-stock-info-test
     * @return void
     */
    public function testShelvesStorageStockInfo()
    {
        // 创建一个超大储位
        factory(WarehouseStorage::class)->create([
            'container_id' => 1000001,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'allow_type' => 'all',
            'commodity_id' => null
        ]);

        $warehouse = WarehouseStorage::query()
            ->whereRaw('container_id::int >= 1000000')
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);

        // 走推荐储位流程
        $url = route('admin.warehouse-entries.shelves-storage-large-volume');
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = $response->json();
        $data = $content['data']['data'][0];
        $this->assertEquals(10, $data['stock_count']);
        $this->assertEquals(1000001, $data['container_id']);
    }
}

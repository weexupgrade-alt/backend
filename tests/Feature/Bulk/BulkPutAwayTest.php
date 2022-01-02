<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodityWarehouse;
use App\BulkStorageBoxItem;
use App\Commodity;
use App\WarehousesStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ZiptoTestCase;

/**
 * 大宗上架测试
 */
class BulkPutAwayTest extends ZiptoTestCase
{
    use RefreshDatabase;
    /**
     * 大转小
     */
    public function testToCommodity()
    {
        $this->withoutExceptionHandling();

        // 1,找到最新的一个大包上架记录
        $bulkBoxItem = BulkStorageBoxItem::latest()->where("count", ">", 0)
            ->first();

        $warehouseId = $bulkBoxItem->box->container->warehouse_id;
        $bulkCommodity = $bulkBoxItem->commodity;
        //读取到转换前的库存；
        $beforeStoage = BulkCommodityWarehouse::getOne($warehouseId, $bulkCommodity->id);

        //2, 发起大转小请求
        $resp = $this->requestWithUser($bulkCommodity->user)->patch(route("bulk.commodities.change-type", [
            'id' => $bulkCommodity->id
        ]), [
            'count' => 1,
        ]);

        //3, 判断请求成功
        $resp->assertSuccessful();

        //4, 判断有了一个对应的小包产品
        $commodity = Commodity::where("SKU", $bulkCommodity->SKU)->first();
        $this->assertNotNull($commodity);


        // 5， 判断大宗库存是否正确
        $afterStorage = BulkCommodityWarehouse::getOne($warehouseId, $bulkCommodity->id);
        $this->assertEquals($afterStorage->storage_count, $beforeStoage->storage_count - 1);


        // 7，判断最新一条上架记录，记录的是原大宗的上架时间
        $warehouseStorage = WarehousesStorage::findContainer($commodity->id, $warehouseId);
        $storageCommodity = $warehouseStorage->storageCommidty->sortByDesc("id")->first();

        $this->assertEquals($storageCommodity->put_on_at, $bulkBoxItem->put_on_at);
        $this->assertEquals($storageCommodity->count, 1);

    }
}

<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Models\UserPanel\User;
use App\WarehousesStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ZiptoTestCase;
use Tests\Helper\ResetPanelUser;

/**
 * 大宗上架测试
 */
class BulkPutAwayTest extends ZiptoTestCase
{

    //    use ResetPanelUser;
    //    use RefreshDatabase;

    /**
     * 大转小
     */
    public function testToCommodity()
    {
        $this->withoutExceptionHandling();

        //构建大宗商品
        $bulkCommodity = factory(BulkCommodity::class)->create();
        //构建库存记录
        $warehouse_id = $bulkCommodity->warehouse_id;
        $beforeStoage = factory(BulkCommodityWarehouse::class)->create([
            'warehouse_id' => $warehouse_id,
            'commodity_id' => $bulkCommodity->id,
        ]);

        //用户增加余额
        User::find($bulkCommodity->user_id)->getBalance();

        //构建 bulkwarehousestorage
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouse_id,
            'type' => 'truck' //only truck can pass this test , why ?
        ]);

        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box->id
        ]);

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
        //$afterStorage = BulkCommodityWarehouse::getOne($warehouse_id, $bulkCommodity->id);
        $afterStorage = $bulkCommodity->commodityWarehouse($warehouse_id);
        $this->assertEquals($afterStorage->total_mounted_count, $beforeStoage->total_mounted_count - 1);


        // 7，判断最新一条上架记录，记录的是原大宗的上架时间
        $warehouseStorage = WarehousesStorage::findContainer($commodity->id, $warehouse_id);
        $storageCommodity = $warehouseStorage->storageCommodity->sortByDesc("id")->first();

        $this->assertEquals($storageCommodity->put_on_at, $boxItem->put_on_at);
        $this->assertEquals($storageCommodity->count, 1);
    }
}

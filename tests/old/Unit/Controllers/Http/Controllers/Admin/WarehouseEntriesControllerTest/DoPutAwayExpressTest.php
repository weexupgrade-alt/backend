<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Warehouse;
use App\WarehouseStorage;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class DoPutAwayExpressTest extends UnitTestCase
{
    public function testExpressDoPut()
    {
        // 测试一下快递类型的入库单，上架的时候，箱子状态是否改变， 以及在上架之前的数量判断
        $entry = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $commodity = factory(Commodity::class)->create();
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $item = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'count' => 30,
        ]);
        $box->state = InboundOrderBox::STATE_STOCKTAKE;
        $box->save();

        // 整理上架数据
        // 拿出来一个储位，整理上架数据
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('allow_type', 'all')
            ->orderBy('id')
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

//        $requestData = [
//            'id' => $entry->id,
//            'stocktake_id' => $stockTake->id,
//            'shelves_data' => [
//                [
//                    'commodity_id' => $commodity->id,
//                    'SKU' => $commodity->SKU,
//                    'barCode' => $commodity->barCode,
//                    'storage_area' => Warehouse::AREA_STACK,
//                    'container_id' => $storage->container_id,
//                    'container_type' => $storage->container_type,
//                    'count' => 40,
//                    'maxcount' => '100',
//                    'stocktake_item_id' => $item1->id,
//                ],
//            ],
//        ];
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);

        // 在正常上架一次试试
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'barCode' => $commodity->barCode,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 30,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
        $response->assertOk();

        // 查看一下箱子状态，
        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_CHECKED, $box->state);

//        $requestData = [
//            'id' => $entry->id,
//            'stocktake_id' => $stockTake->id,
//            'shelves_data' => [
//                [
//                    'commodity_id' => $commodity->id,
//                    'SKU' => $commodity->SKU,
//                    'barCode' => $commodity->barCode,
//                    'storage_area' => Warehouse::AREA_STACK,
//                    'container_id' => $storage->container_id,
//                    'container_type' => $storage->container_type,
//                    'count' => 30,
//                    'maxcount' => '100',
//                    'stocktake_item_id' => $item1->id,
//                ],
//            ],
//        ];
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '箱子 1 已经上架过，不能再次上架'
//            ]);

        // 修改1号箱子的状态，再试一次
//        $box->state = InboundOrderBox::STATE_STOCKTAKE;
//        $box->save();
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);
    }
}
// @codingStandardsIgnoreEnd

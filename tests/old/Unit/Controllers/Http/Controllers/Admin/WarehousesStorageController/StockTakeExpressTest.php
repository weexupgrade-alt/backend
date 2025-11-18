<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehousesStorageController;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class StockTakeExpressTest extends UnitTestCase
{
    /**
     * 测试一下预处理入库单，快递类型头程清点情况
     * @return void
     */
    public function testExpressStockTake()
    {
        $url = route('admin.warehouse-storage.stock-take');
        $commodity1 = factory(Commodity::class)->create();
        $commodity2 = factory(Commodity::class)->create();
        $commodity3 = factory(Commodity::class)->create();

        $inbound = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'entry_type' => InboundOrder::TYPE_EXPRESS,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'boxId' => 1,
        ]);
        $box1->state = InboundOrderBox::STATE_RECEIVED;
        $box1->save();

        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'boxId' => 2,
        ]);
        $box2->state = InboundOrderBox::STATE_RECEIVED;
        $box2->save();

        $item1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $box1->id,
            'count' => 10,
        ]);
        $item2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $box1->id,
            'count' => 10,
        ]);
        $item3 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $box2->id,
            'count' => 10,
        ]);
        $item4 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity3->id,
            'box_id' => $box2->id,
            'count' => 10,
        ]);

        $inbound->changeState(InboundOrder::STATE_SHIPPING);

        // 整理清点数据，首先产品1 直接清点两个箱子
        $requestData = [
            'source_id' => $inbound->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity2->length,
                    'width' => $commodity2->width,
                    'height' => $commodity2->height,
                    'weight' => $commodity2->weight,
                    'id' => $commodity2->id,
                    'count' => 10,
                    'unqualified_count' => 0,
                    'box_id' => $box2->boxId,
                ],
                [
                    'length' => $commodity1->length,
                    'width' => $commodity1->width,
                    'height' => $commodity1->height,
                    'weight' => $commodity1->weight,
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 0,
                    'box_id' => $box1->boxId,
                ],
            ],
        ];

//        $url = route('admin.warehouse-storage.stock-take');
//        $response = $this->adminSignIn()->post($url, $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '快递类型的入库单，每次只能清点一个箱子内的物品'
//            ]);

        // 换一种方法， 产品2 是混在两个箱子内的， 直接两箱混合清点产品2
        $requestData = [
            'source_id' => $inbound->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity2->length,
                    'width' => $commodity2->width,
                    'height' => $commodity2->height,
                    'weight' => $commodity2->weight,
                    'id' => $commodity2->id,
                    'count' => 10,
                    'unqualified_count' => 0,
                    'box_id' => $box1->boxId . ',' . $box2->boxId,
                ],
            ],
        ];
//        $response = $this->adminSignIn()->post($url, $requestData);
//
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '快递类型的入库单，每次只能清点一个箱子'
//            ]);

        // 先清点一个
        $requestData = [
            'source_id' => $inbound->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity2->length,
                    'width' => $commodity2->width,
                    'height' => $commodity2->height,
                    'weight' => $commodity2->weight,
                    'id' => $commodity2->id,
                    'count' => 10,
                    'unqualified_count' => 0,
                    'box_id' => $box1->boxId,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 在次清点相同的
//        $response = $this->adminSignIn()->post($url, $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '该入库单箱子已经清点过了，不能重复清点'
//            ]);

        // 好的，接下来测试一下， 该入库单已经上架了一些产品，
        // 现在，准备清点的数量 + 已上架的数量 > 该箱子的总数量， 那么就报错
        $inbound->item_real_count = 100;
        $inbound->save();

        $requestData = [
            'source_id' => $inbound->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity3->length,
                    'width' => $commodity3->width,
                    'height' => $commodity3->height,
                    'weight' => $commodity3->weight,
                    'id' => $commodity3->id,
                    'count' => 10,
                    'unqualified_count' => 0,
                    'box_id' => $box2->boxId,
                ],
            ],
        ];
//        $response = $this->adminSignIn()->post($url, $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);

        // 查看一下箱子状态是否改变，是否变为已清点状态
        $box1->refresh();
        $this->assertEquals(InboundOrderBox::STATE_STOCKTAKE, $box1->state);
    }
}
// @codingStandardsIgnoreEnd

<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\Commodity;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Mockery\MockInterface;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class BatchShelvesTest extends UnitTestCase
{
    /**
     * 退仓批量上架，单个商品上架多个储位出现问题
     * @test
     * @group batch-return-plan-shelves-error
     */
    public function testBatchReturnPlanShelvesError()
    {
        $this->artisan('migrate');
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        // 整理一下数据
        $userId = 80000;
        $warehouseId = 1;
        // 一个产品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        // 两个退仓计划
        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);

        // 两个退仓箱子
        $returnPlanBox1 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan1->id,
            'trackingNumber' => 'returnPlanBox1',
        ]);
        $returnPlanBox2 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan2->id,
            'trackingNumber' => 'returnPlanBox2',
        ]);

        // 两个箱子详情
        $returnPlanBoxItem1 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 1,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        $returnPlanBoxItem2 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 10,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox2->id,
        ]);

        // 两个清点单
        $stockTake1 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan1->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan2->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);

        // 两个清点详情
        $stockTakeItem1 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem1->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem1->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem1->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem2->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem2->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem2->box_id,
            'put_item_count' => 0,
        ]);

        // 整理出来两个储位 来进行上架
        $storage = WarehouseStorage::query()
            ->where([
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_STACK,
            ])->whereNull('commodity_id')
            ->limit(2)
            ->get();

        // 整理上架数据
        $requestData = [
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'container_id' => $storage[0]->container_id,
                    'count' => 1,
                    'maxcount' => 1,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'container_id' => $storage[1]->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                ]
            ],
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id}",
        ];

        // 开始上架
        $batchUrl = 'admin.return-plan-entries.put-away-batch-shelves';
        $response = $this->adminSignIn()->post(route($batchUrl), $requestData);
        $response->assertOk();
    }

    /**
     * @test
     * @group batch-return-plan-shelves-test
     * 多个退仓单进行清点， 然后多个退仓单进行批量推荐
     * 尝试推荐三个清点单的三个不同商品来进行上架
     * A清点单：a，b两个商品
     * B请点单：b，c两个商品
     * C清点单：c，a两个商品
     */
    public function testBatchReturnPlanShelves()
    {
        $this->artisan('migrate');
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        // 整理下基础数据内容
        $userId = 80000;
        $warehouseId = 1;
        $url = 'admin.warehouse-entries.recommend';
        // 三个商品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan3 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);

        // 退仓箱子，每个退仓清点都设置一个箱子，每个箱子内设置两个产品
        $returnPlanBox1 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan1->id,
            'trackingNumber' => 'returnPlanBox1',
        ]);
        $returnPlanBox2 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan2->id,
            'trackingNumber' => 'returnPlanBox2',
        ]);
        $returnPlanBox3 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan3->id,
            'trackingNumber' => 'returnPlanBox3',
        ]);

        // 创建退仓箱子物品详情
        // 箱子1 两个产品
        $returnPlanBoxItem1 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 1,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        $returnPlanBoxItem2 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity2->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        // 箱子2 两个产品
        $returnPlanBoxItem3 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 3,
            'commodity_id' => $commodity2->id,
            'box_id' => $returnPlanBox2->id,
        ]);
        $returnPlanBoxItem4 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 4,
            'commodity_id' => $commodity3->id,
            'box_id' => $returnPlanBox2->id,
        ]);

        // 箱子3 两个产品
        $returnPlanBoxItem5 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 5,
            'commodity_id' => $commodity3->id,
            'box_id' => $returnPlanBox3->id,
        ]);
        $returnPlanBoxItem6 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 6,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox3->id,
        ]);

        // 开始制作清点数据，每个箱子对应一个清点单，每个清点单有两个产品
        $stockTake1 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan1->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan2->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake3 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan3->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);

        // 制作清点单详情数据
        $stockTakeItem1 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem1->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem1->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem1->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem2->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem2->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem2->box_id,
            'put_item_count' => 0,
        ]);

        $stockTakeItem3 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem3->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem3->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem3->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem4 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem4->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem4->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem4->box_id,
            'put_item_count' => 0,
        ]);

        $stockTakeItem5 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake3->id,
            'commodity_id' => $returnPlanBoxItem5->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem5->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem5->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem6 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake3->id,
            'commodity_id' => $returnPlanBoxItem6->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem6->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem6->box_id,
            'put_item_count' => 0,
        ]);

        // 触发下错误
        $stockTakeItem6->warehouse_id = 2;
        $stockTakeItem6->save();

        // 走批量查询清点数据接口，看下能否批量拿到清点数据
        $stockTakeUrl = 'admin.warehouse-storage.get-stock-take';
        $requestData = [
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'tracking' => "{$returnPlanBox1->trackingNumber},{$returnPlanBox2->trackingNumber}",
        ];
        $response = $this->adminSignIn()->get(route($stockTakeUrl, $requestData));
        $response->assertOk();

        // 整理下数据，开始走批量储位推荐
        $requestData = [
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'is_batch_stocktake' => true,
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id},{$stockTake3->id}",
        ];

        $response = $this->adminSignIn()->get(route($url, $requestData));
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('不可以同时推荐多个仓库仓库的清点单', $content['message']);

        // 修正数据
        $stockTakeItem6->warehouse_id = $warehouseId;
        $stockTakeItem6->save();

        // 再次请求
        $response = $this->adminSignIn()->get(route($url, $requestData));
        $response->assertOk();
        $content = json_decode($response->content(), true);

//        print_r($content['data']['data']);die;

        $batchUrl = 'admin.return-plan-entries.put-away-batch-shelves';
        // 根据推荐回来的储位，开始整理上架数据
        $shelvesData = $content['data']['data'];
        foreach ($shelvesData as $k => &$datum) {
            if ($datum['storage_area'] != Warehouse::AREA_STACK) {
                unset($shelvesData[$k]);
            }
            $datum['count'] = $datum['stock_count'];
            $datum['maxcount'] = $datum['stock_count'];
        }
        $requestData = [
            'shelves_data' => $shelvesData,
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id},{$stockTake3->id}",
        ];
        $response = $this->adminSignIn()->post(route($batchUrl), $requestData);
        $response->assertOk();

        // 上架成功， 看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->get()->toArray();
        $this->assertCount(6, $log);
        // 看下批次
        $batch = PutawayWarehouseStorageBatch::query()->orderByDesc('id')->get()->toArray();
        // 应该是6个批次
        $this->assertCount(6, $batch);

        // 看下储位箱子
        $box = WarehouseStorageBox::query()->orderByDesc('id')->get()->toArray();
        // 占据了3个储位，应该三个箱子
        $this->assertCount(3, $box);

        // 看下上架批次
        $boxItem = WarehouseStorageBoxCommodity::query()->orderByDesc('id')->get()->toArray();
        // 应该有6个上架批次
        $this->assertCount(6, $boxItem);
    }
}
// @codingStandardsIgnoreEnd

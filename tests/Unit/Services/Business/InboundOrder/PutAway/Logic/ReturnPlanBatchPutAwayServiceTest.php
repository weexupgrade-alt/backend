<?php

namespace Services\Business\InboundOrder\PutAway\Logic;

use App\AdminUser;
use App\Commodity;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Warehouse;
use App\WarehouseStorage;
use Tests\TestCase;

class ReturnPlanBatchPutAwayServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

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
        $service = PutAwayService::getService('return_plan_batch_put_away', $requestData);
        $service->handle();

        $storage1 = $storage[0];
        $storage2 = $storage[1];

        $storage1->refresh();
        $this->assertEquals(1, $storage1->total_mounted_count);

        $storage2->refresh();
        $this->assertEquals(10, $storage2->total_mounted_count);
    }
}

<?php

namespace CommodityMerge;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Tests\Unit\UnitTestCase;

class OneToManyMerge extends UnitTestCase
{
    /**
     * 验证一对多的合并
     * @return void
     */
    public function testOneManyMerge()
    {
        $this->artisan('migrate');

        // 一个小包产品，2个大宗产品，3个产品SKU 相同
        $sku = 'zpcTestSku';
        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
            'barCode' => 10000,
        ]);

        // 生成两个大宗产品
        $bulkCommodity1 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
            'barCode' => 20000,
        ]);
        $bulkCommodity2 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
            'barCode' => 30000,
        ]);
        // 创建一个最终合并的产品
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
        ]);
        // 创建三个合并计划
        $plan1 = factory(CommodityPlan::class)->create([
            'user_id' => $userId,
            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
            'from_commodity_id' => $commodity->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_DRAFT,
        ]);
        $plan2 = factory(CommodityPlan::class)->create([
            'user_id' => $userId,
            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
            'from_commodity_id' => $bulkCommodity1->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_DRAFT,
        ]);
        $plan2 = factory(CommodityPlan::class)->create([
            'user_id' => $userId,
            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
            'from_commodity_id' => $bulkCommodity2->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_DRAFT,
        ]);

        // 整理一下大宗的数据，查看合并完成之后 一些表的数据是否正常
        // warehouse_comodities_areas
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $bulkCommodity1->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $bulkCommodity2->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 2,
            'commodity_id' => $bulkCommodity1->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 2,
            'commodity_id' => $bulkCommodity2->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        // v2_commodity_warehouses
        factory(BulkCommodityWarehouse::class)->create([
            'commodity_id' => $bulkCommodity1->id,
            'warehouse_id' => 1,
            'total_mounted_count' => 1,
            'sorting_count' => 1,
        ]);
        factory(BulkCommodityWarehouse::class)->create([
            'commodity_id' => $bulkCommodity2->id,
            'warehouse_id' => 1,
            'total_mounted_count' => 2,
            'sorting_count' => 2,
        ]);
        factory(BulkCommodityWarehouse::class)->create([
            'commodity_id' => $bulkCommodity1->id,
            'warehouse_id' => 2,
            'total_mounted_count' => 1,
            'sorting_count' => 1,
        ]);
        factory(BulkCommodityWarehouse::class)->create([
            'commodity_id' => $bulkCommodity2->id,
            'warehouse_id' => 2,
            'total_mounted_count' => 2,
            'sorting_count' => 2,
        ]);

        BulkCommodityWarehouse::query()->get()->each(function ($item) {
            $item->delete();
        });

        // 合并之前，整理一些出入库日志的数据
        factory(BulkWarehouseInventoryLog::class)->create([
            'commodity_id' => $bulkCommodity1->id,
            'after_quantity' => 10,
            'container_id' => '123456',
            'container' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(BulkWarehouseInventoryLog::class)->create([
            'commodity_id' => $bulkCommodity2->id,
            'after_quantity' => 10,
            'container_id' => '789456',
            'container' => 2,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        $plan1->oneToManyMerge();

        $newBigCommodity = BulkCommodity::query()->where('SKU', $sku)->get();
        $this->assertCount(1, $newBigCommodity);

        $newLog = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $newBigCommodity[0]->id)
            ->orderByDesc('id')
            ->get();
        $this->assertCount(6, $newLog);

        $areas = WarehouseCommoditiesArea::query()->get();
        $this->assertCount(2, $areas);
        foreach ($areas as $area) {
            $this->assertEquals($newBigCommodity[0]->id, $area->commodity_id);
        }

        $commodityWarehouse = BulkCommodityWarehouse::query()->get();
        $this->assertCount(2, $commodityWarehouse);
        foreach ($commodityWarehouse as $cw) {
            $this->assertEquals(3, $cw->total_mounted_count);
            $this->assertEquals(3, $cw->sorting_count);
        }

        // 原本的下包产品应该被删除
        $commodity = Commodity::query()->withTrashed()->where('barCode', '10000')->first();
        $this->assertNotNull($commodity->deleted_at);

        // 查询新的产品创建出来了没有
        $newMixCommodity = Commodity::query()->where('SKU', $sku)->first();
        $this->assertEquals($uniqueCommodity->barCode, $newMixCommodity->barCode);
        $this->assertEquals($uniqueCommodity->SKU, $newMixCommodity->SKU);
    }
}

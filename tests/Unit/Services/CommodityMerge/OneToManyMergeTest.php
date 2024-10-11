<?php

namespace CommodityMerge;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityPlan;
use App\Services\CommodityMerge\MergeCommodity;
use App\UniqueCommodity;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Unit\UnitTestCase;

class OneToManyMergeTest extends UnitTestCase
{
    /**
     * @test
     * 测试一种情况，如果一对多合并，已经有完成的合并计划，那么阻止合并
     */
    public function testMergeState()
    {
        $userId = 80000;
        $bulkCommodity1 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkCommodity2 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => $userId,
        ]);

        $commodityPlan = factory(CommodityPlan::class)->create([
            'from_commodity_id' => $bulkCommodity1->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_PROCESSED
        ]);
        factory(CommodityPlan::class)->create([
            'from_commodity_id' => $bulkCommodity2->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_PROCESSING
        ]);
        factory(CommodityPlan::class)->create([
            'from_commodity_id' => $commodity->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_WAITING_FOR_BUSINESS_END
        ]);

        $merge = new MergeCommodity($commodityPlan->id, $commodityPlan);
        try {
            $merge->merge();
        } catch (\Throwable $e) {
            $this->assertEquals('已经有完成的合并计划了，请检查后再次尝试', $e->getMessage());
        }
    }

    /**
     * 验证一对多的合并
     * @return void
     */
//    public function testOneManyMerge()
//    {
//        $this->artisan('migrate');
//        // 将当前时间设置为下午 2 点
//        $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
//        Carbon::setTestNow($desiredTime);
//
//        // 一个小包产品，2个大宗产品，3个产品SKU 相同
//        $sku = 'zpcTestSku';
//        $userId = 80000;
//
//        $commodity = factory(Commodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//            'barCode' => 10000,
//        ]);
//
//        // 生成两个大宗产品
//        $bulkCommodity1 = factory(BulkCommodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//            'barCode' => 20000,
//        ]);
//        $bulkCommodity2 = factory(BulkCommodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//            'barCode' => 30000,
//        ]);
//        // 创建一个最终合并的产品
//        $uniqueCommodity = factory(UniqueCommodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//        ]);
//        // 创建三个合并计划
//        $plan1 = factory(CommodityPlan::class)->create([
//            'user_id' => $userId,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'from_commodity_id' => $commodity->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_DRAFT,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'user_id' => $userId,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'from_commodity_id' => $bulkCommodity1->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_DRAFT,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'user_id' => $userId,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'from_commodity_id' => $bulkCommodity2->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_DRAFT,
//        ]);
//
//        // 整理一下大宗的数据，查看合并完成之后 一些表的数据是否正常
//        // warehouse_comodities_areas
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 1,
//            'commodity_id' => $bulkCommodity1->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 1,
//            'commodity_id' => $bulkCommodity2->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 2,
//            'commodity_id' => $bulkCommodity1->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 2,
//            'commodity_id' => $bulkCommodity2->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//
//        // 创建两个储位来存放两个产品
//        $storage1 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 1,
//            'maxcount' => 5,
//        ]);
//        $storage2 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity2,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 2,
//            'maxcount' => 6,
//        ]);
//        $storage3 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 3,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 1,
//            'maxcount' => 6,
//        ]);
//        $storage4 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 3,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 2,
//            'maxcount' => 6,
//        ]);
//        $box1 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage1->id,
//            'storage_area' => $storage1->storage_area,
//        ]);
//        $box2 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage2->id,
//            'storage_area' => $storage2->storage_area,
//        ]);
//        $box3 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage3->id,
//            'storage_area' => $storage3->storage_area,
//        ]);
//        $box4 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage4->id,
//            'storage_area' => $storage4->storage_area,
//        ]);
//        $item1 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage1->warehouse_id,
//            'storage_area' => $storage1->storage_area,
//            'commodity_id' => $storage1->commodity_id,
//            'container_id' => $storage1->container_id,
//            'box_id' => $box1->id,
//            'count' => 5,
//            'mounted_count' => 5,
//        ]);
//        $item2 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage2->warehouse_id,
//            'storage_area' => $storage2->storage_area,
//            'commodity_id' => $storage2->commodity_id,
//            'container_id' => $storage2->container_id,
//            'box_id' => $box2->id,
//            'count' => 6,
//            'mounted_count' => 6,
//        ]);
//        $item3 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage3->warehouse_id,
//            'storage_area' => $storage3->storage_area,
//            'commodity_id' => $storage3->commodity_id,
//            'container_id' => $storage3->container_id,
//            'box_id' => $box3->id,
//            'count' => 6,
//            'mounted_count' => 6,
//        ]);
//        $item4 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage4->warehouse_id,
//            'storage_area' => $storage4->storage_area,
//            'commodity_id' => $storage4->commodity_id,
//            'container_id' => $storage4->container_id,
//            'box_id' => $box4->id,
//            'count' => 7,
//            'mounted_count' => 7,
//        ]);
//
//        // 清除自动添加的数据
//        DB::table('v2_commodity_warehouses')->delete();
//        // v2_commodity_warehouses
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity1->id,
//            'warehouse_id' => 1,
//            'total_mounted_count' => 1,
//            'sorting_count' => 1,
//        ]);
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity1->id,
//            'warehouse_id' => 2,
//            'total_mounted_count' => 1,
//            'sorting_count' => 1,
//        ]);
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity2->id,
//            'warehouse_id' => 1,
//            'total_mounted_count' => 2,
//            'sorting_count' => 2,
//        ]);
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity2->id,
//            'warehouse_id' => 2,
//            'total_mounted_count' => 2,
//            'sorting_count' => 2,
//        ]);
//
//        BulkCommodityWarehouse::query()->get()->each(function ($item) {
//            $item->delete();
//        });
//
//        $plan1->oneToManyMerge();
//
//        $newBigCommodity = BulkCommodity::query()->where('SKU', $sku)->get();
//        $this->assertCount(1, $newBigCommodity);
//
//        $newLog = BulkWarehouseInventoryLog::query()
//            ->where('commodity_id', $bulkCommodity1->id)
//            ->orderByDesc('id')
//            ->get();
//        $this->assertCount(3, $newLog);
//
//        $newLog = BulkWarehouseInventoryLog::query()
//            ->where('commodity_id', $newBigCommodity[0]->id)
//            ->orderByDesc('id')
//            ->get();
//        $this->assertCount(4, $newLog);
//
//        $newLog->unique('warehouse_id')->each(function ($item) {
//            if ($item->warehouse_id == 1) {
//                $this->assertEquals(11, $item->total_quantity);
//                $this->assertEquals(11, $item->after_quantity);
//            } elseif ($item->warehouse_id == 3) {
//                $this->assertEquals(13, $item->total_quantity);
//                $this->assertEquals(13, $item->after_quantity);
//            }
//        });
//
//        $areas = WarehouseCommoditiesArea::query()->get();
//        $this->assertCount(2, $areas);
//        foreach ($areas as $area) {
//            $this->assertEquals($newBigCommodity[0]->id, $area->commodity_id);
//        }
//
//        $commodityWarehouse = BulkCommodityWarehouse::query()->get();
//        foreach ($commodityWarehouse as $cw) {
//            if (in_array($cw->warehouse_id, [1, 2])) {
//                $this->assertEquals(3, $cw->total_mounted_count);
//                $this->assertEquals(3, $cw->sorting_count);
//            }
//        }
//
//        // 原本的下包产品应该被删除
//        $commodity = Commodity::query()->withTrashed()->where('barCode', '10000')->first();
//        $this->assertNotNull($commodity->deleted_at);
//
//        // 查询新的产品创建出来了没有
//        $newMixCommodity = Commodity::query()->where('SKU', $sku)->first();
//        $this->assertEquals($uniqueCommodity->barCode, $newMixCommodity->barCode);
//        $this->assertEquals($uniqueCommodity->SKU, $newMixCommodity->SKU);
//        Carbon::setTestNow();
//        // unique_commodity_id 是否为计划的 to_commodity_id
//        $this->assertEquals($uniqueCommodity->id, $newMixCommodity->unique_commodity_id);
//
//        // 新创建的大宗产品的 unique_commodity_id 是否为计划的 to_commodity_id
//        $newBulkCommodity = $newBigCommodity[0];
//        $this->assertEquals($uniqueCommodity->id, $newBulkCommodity->unique_commodity_id);
//
//        // 大宗小包商品的 unique_commodity_id 是否为计划的目标商品 id
//        $this->assertEquals($plan1->to_commodity_id, $newMixCommodity->unique_commodity_id);
//        $this->assertEquals($plan1->to_commodity_id, $newBulkCommodity->unique_commodity_id);
//    }

    /**
     * 验证一对多的合并 - 多个大宗商品，0 个小包商品
     * @return void
     */
//    public function testOneManyMergeMuiltBulkZeroCommodity()
//    {
//        $this->artisan('migrate');
//        // 将当前时间设置为下午 2 点
//        $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
//        Carbon::setTestNow($desiredTime);
//
//        // 2个大宗产品，2个产品SKU 相同
//        $sku = 'zpcTestSku';
//        $userId = 80000;
//
//        // 生成两个大宗产品
//        $bulkCommodity1 = factory(BulkCommodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//            'barCode' => 20000,
//        ]);
//        $bulkCommodity2 = factory(BulkCommodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//            'barCode' => 30000,
//        ]);
//        // 创建一个最终合并的产品
//        $uniqueCommodity = factory(UniqueCommodity::class)->create([
//            'user_id' => $userId,
//            'SKU' => $sku,
//        ]);
//        // 创建两个合并计划
//        $plan1 = factory(CommodityPlan::class)->create([
//            'user_id' => $userId,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'from_commodity_id' => $bulkCommodity1->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_DRAFT,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'user_id' => $userId,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//            'from_commodity_id' => $bulkCommodity2->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_DRAFT,
//        ]);
//
//        // 整理一下大宗的数据，查看合并完成之后 一些表的数据是否正常
//        // warehouse_comodities_areas
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 1,
//            'commodity_id' => $bulkCommodity1->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 1,
//            'commodity_id' => $bulkCommodity2->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 2,
//            'commodity_id' => $bulkCommodity1->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//        factory(WarehouseCommoditiesArea::class)->create([
//            'warehouse_id' => 2,
//            'commodity_id' => $bulkCommodity2->id,
//            'storage_area' => Warehouse::AREA_STACK,
//        ]);
//
//        // 创建两个储位来存放两个产品
//        $storage1 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 1,
//            'maxcount' => 5,
//        ]);
//        $storage2 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 2,
//            'maxcount' => 5,
//        ]);
//        $storage3 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 3,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 1,
//            'maxcount' => 6,
//        ]);
//        $storage4 = factory(BulkWarehouseStorage::class)->create([
//            'commodity_id' => $bulkCommodity1,
//            'warehouse_id' => 3,
//            'storage_area' => Warehouse::AREA_STACK,
//            'container_id' => 2,
//            'maxcount' => 6,
//        ]);
//        $box1 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage1->id,
//            'storage_area' => $storage1->storage_area,
//        ]);
//        $box2 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage2->id,
//            'storage_area' => $storage2->storage_area,
//        ]);
//        $box3 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage3->id,
//            'storage_area' => $storage3->storage_area,
//        ]);
//        $box4 = factory(BulkStorageBox::class)->create([
//            'container_id' => $storage4->id,
//            'storage_area' => $storage4->storage_area,
//        ]);
//        $item1 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage1->warehouse_id,
//            'storage_area' => $storage1->storage_area,
//            'commodity_id' => $storage1->commodity_id,
//            'container_id' => $storage1->container_id,
//            'box_id' => $box1->id,
//            'count' => 5,
//            'mounted_count' => 5,
//        ]);
//        $item2 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage2->warehouse_id,
//            'storage_area' => $storage2->storage_area,
//            'commodity_id' => $storage2->commodity_id,
//            'container_id' => $storage2->container_id,
//            'box_id' => $box2->id,
//            'count' => 5,
//            'mounted_count' => 5,
//        ]);
//        $item3 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage3->warehouse_id,
//            'storage_area' => $storage3->storage_area,
//            'commodity_id' => $storage3->commodity_id,
//            'container_id' => $storage3->container_id,
//            'box_id' => $box3->id,
//            'count' => 6,
//            'mounted_count' => 6,
//        ]);
//        $item4 = factory(BulkStorageBoxItem::class)->create([
//            'warehouse_id' => $storage4->warehouse_id,
//            'storage_area' => $storage4->storage_area,
//            'commodity_id' => $storage4->commodity_id,
//            'container_id' => $storage4->container_id,
//            'box_id' => $box4->id,
//            'count' => 7,
//            'mounted_count' => 7,
//        ]);
//
//        // 清除自动添加的数据
//        DB::table('v2_commodity_warehouses')->delete();
//        // v2_commodity_warehouses
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity1->id,
//            'warehouse_id' => 1,
//            'total_mounted_count' => 1,
//            'sorting_count' => 1,
//        ]);
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity1->id,
//            'warehouse_id' => 2,
//            'total_mounted_count' => 1,
//            'sorting_count' => 1,
//        ]);
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity2->id,
//            'warehouse_id' => 1,
//            'total_mounted_count' => 2,
//            'sorting_count' => 2,
//        ]);
//        factory(BulkCommodityWarehouse::class)->create([
//            'commodity_id' => $bulkCommodity2->id,
//            'warehouse_id' => 2,
//            'total_mounted_count' => 2,
//            'sorting_count' => 2,
//        ]);
//
//        BulkCommodityWarehouse::query()->get()->each(function ($item) {
//            $item->delete();
//        });
//
//        $plan1->oneToManyMerge();
//
//        $newBigCommodity = BulkCommodity::query()->where('SKU', $sku)->get();
//
//        $this->assertCount(1, $newBigCommodity);
//
//        $newLog = BulkWarehouseInventoryLog::query()
//            ->where('commodity_id', $newBigCommodity[0]->id)
//            ->orderByDesc('id')
//            ->get();
//        $this->assertCount(4, $newLog);
//
//        $newLog->unique('warehouse_id')->each(function ($item) {
//            if ($item->warehouse_id == 1) {
//                $this->assertEquals(10, $item->total_quantity);
//                $this->assertEquals(10, $item->after_quantity);
//            } elseif ($item->warehouse_id == 3) {
//                $this->assertEquals(13, $item->total_quantity);
//                $this->assertEquals(13, $item->after_quantity);
//            }
//        });
//
//        $areas = WarehouseCommoditiesArea::query()->get();
//        $this->assertCount(2, $areas);
//        foreach ($areas as $area) {
//            $this->assertEquals($newBigCommodity[0]->id, $area->commodity_id);
//        }
//
//        $commodityWarehouse = BulkCommodityWarehouse::query()->get();
//        foreach ($commodityWarehouse as $cw) {
//            if (in_array($cw->warehouse_id, [1, 2])) {
//                $this->assertEquals(3, $cw->total_mounted_count);
//                $this->assertEquals(3, $cw->sorting_count);
//            }
//        }
//
//        // 新创建的大宗产品的 unique_commodity_id 是否为计划的 to_commodity_id
//        $newBulkCommodity = $newBigCommodity[0];
//        $this->assertEquals($uniqueCommodity->id, $newBulkCommodity->unique_commodity_id);
//
//        // 大宗商品的 unique_commodity_id 是否为计划的目标商品 id
//        $this->assertEquals($plan1->to_commodity_id, $newBulkCommodity->unique_commodity_id);
//    }
}

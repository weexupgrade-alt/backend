<?php

namespace Sys\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Tests\Unit\UnitTestCase;

class CheckMergeDeleteResultTest extends UnitTestCase
{
//    public function testCommonTest()
//    {
//        // 找个已删除的产品
//        $unique = factory(UniqueCommodity::class)->create([
//            'deleted_at' => now(),
//        ]);
//        $unique->deleted_at = now();
//        $unique->save();
//        $commodity = factory(Commodity::class)->create([
//            'deleted_at' => now(),
//        ]);
//        $commodity->deleted_at = now();
//        $commodity->save();
//
//        $plan = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_DELETE
//        ]);
//        $storage = factory(WarehousesStorage::class)->create([
//            'warehouse_id' => 1,
//            'commodity_id' => $commodity->id,
//        ]);
//        // 给已删除的产品 加一些库存
//        $storageCommodity = factory(WarehousesStorageCommodity::class)->create([
//            'warehouse_id' => 1,
//            'commodity_id' => $commodity->id,
//            'mounted_count' => 3,
//            'container_id' => $storage->container_id,
//            'storage_area' => $storage->storage_area,
//        ]);
//
//        // 新增一些业务占用
//        $entry = factory(WarehouseEntry::class)->create([
//            'user_id' => 80000,
//            'warehouse_id' => 1,
//        ]);
//        $entryBox = factory(WarehouseEntryBox::class)->create([
//            'entry_id' => $entry->id,
//        ]);
//        $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $entryBox->id,
//        ]);
//
//        ob_start();
//        $this->artisan('sys:commodity-merge:check-merge-delete-result');
//
//        $output = ob_get_clean();
//        $this->assertStringContainsString("仓库：1，储位箱子物品表：{$storageCommodity->id}，产品ID：{$commodity->id}，已删除产品依然存在库存，请调查员前往调查", $output);
//        $this->assertStringContainsString("v2产品：{$commodity->id}，走的删除计划，但是有未完成的业务，请调查员前往调查", $output);
//    }
}

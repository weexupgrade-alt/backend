<?php

namespace Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Warehouse;
use Tests\Unit\UnitTestCase;

class BulkWarehouseCommoditiesTest extends UnitTestCase
{
    /**
     * 大宗头程上级列表，进行一些补充测试
     * @group bulk-warehouse-commodities-test
     */
    public function testWarehouseCommodities()
    {
        // 整理一些数据
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        // 大宗储位表
        $storage = factory(BulkWarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 大宗箱子表
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 大宗箱子物品表
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'mounted_count' => 20,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);

        // 开始进行查询
        $baseUrl = 'admin.bulk-warehouse-commodities';

        $response = $this->adminSignIn()->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);

        // 加一个排序条件查看结果是否符合预期
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'orderBy' => 'bulk_warehouse_entry'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);
    }
}

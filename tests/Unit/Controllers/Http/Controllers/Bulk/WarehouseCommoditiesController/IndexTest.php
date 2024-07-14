<?php

namespace Http\Controllers\Bulk\WarehouseCommoditiesController;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use App\Warehouse;
use Tests\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    /**
     * @group test-home-bulk-warehouse-commodities-index
     */
    public function testIndex()
    {
        $user = User::query()->find(80000);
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
        $baseUrl = 'bulk.warehouse-commodities';
        $response = $this->signIn($user)->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);

        // 加一个排序条件查看结果是否符合预期
        $response = $this->signIn($user)->get(route($baseUrl, [
            'orderBy' => 'bulk_warehouse_entry'
        ]));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);

        // 加一个禁用条件查看结果是否符合预期
        $response = $this->signIn($user)->get(route($baseUrl, [
            'orderBy' => 'bulk_warehouse_entry',
            'isEnabled' => 'false',
        ]));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 产品禁用 应该一条数据都查询不出来
        $this->assertEquals(0, $content['data']['total']);
    }
}

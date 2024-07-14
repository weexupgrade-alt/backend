<?php

namespace Http\Controllers\Admin\BulkScatteredPutAwayController;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Warehouse;
use Tests\Unit\UnitTestCase;

class AdoptPutAwayTest extends UnitTestCase
{
    /**
     * @test
     * @group bulk-scattered-adopt-put-away
     */
    public function testAdoptPutAwayTest()
    {
        // 测试大宗零星上下架的通过性
        $url = 'admin.bulk-scattered-put-away.shelves';
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);

        // 整理一个密集区储位上架
        $storage = factory(BulkWarehouseStorage::class)->create([
            'allow_type' => 'all',
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);

        // 整理上架数据
        // 随便触发个错误看看
        $requestData = [
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
//                    'count' => 10,
                    'maxcount' => 12,
                ],
            ],
            'warehouse_id' => $warehouseId
        ];

        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品数量必须填写', $content['message']);

        // 整理上架数据
        // 随便触发个错误看看
        $requestData = [
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => 2,
                ],
            ],
            'warehouse_id' => $warehouseId
        ];

        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals("储位：{$storage->container_id} 当前容量已超最大容量", $content['message']);

        $requestData['shelves_data'][0]['maxcount'] = 10;
        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertStatus(200);
    }
}

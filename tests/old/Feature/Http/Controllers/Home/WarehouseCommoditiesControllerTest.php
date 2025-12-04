<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BackendTask;
use App\Commodity;
use App\Models\Async\ExportOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @return void
     * @group ExcelExport221
     */
    public function testIndex()
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];

        $container1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container1->id,
        ]);
        $container2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container2->id,
        ]);
        $container2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity2']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box3 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container2->id,
        ]);

        $arrWarehouseData = [
            'ware1' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'mounted_count' => 1,
                'released_at' => null,
                'box_id' => $box1->id,
            ]),
            'ware2' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'mounted_count' => 2,
                'released_at' => null,
                'box_id' => $box2->id,
            ]),
            'ware3' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity2'],
                'warehouse_id' => 1,
                'container_id' => $container2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'mounted_count' => 3,
                'released_at' => null,
                'box_id' => $box3->id,
            ]),
        ];

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        $bodyList = array(
            0 =>
                array(
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
        );

        // 一个没有库存的商品
        $commodityWithoutStorage = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-commodities
             * method = HEAD
             * body = [{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgxMTExMDM4LCJleHAiOjE2ODExOTc0MzgsIm5iZiI6MTY4MTExMTAzOCwianRpIjoiZklscVh0UnR2VklXVHBNaiIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-fjHFGWjAl0LkI5uWG7zNjMwz-u6J0ARaLQQ5ZrrPs4","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/warehouse-commodities', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);

            $taskId = $responseArray['data']['id'];
            // 插入到确认出库单 ID 表
            $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
                ->post('/async-excel-writer-task-data', [
                'taskId' => $taskId,
                'exportExcel' => true,
                'ids' => $arrData['commodity1']->id . ',' . $arrData['commodity2']->id,
                'identifying' => 'AsyncTask',
                'UserId' => 80000,
            ]);
            $response->assertStatus(200);
            // 检查数据是否正确
            $res = ExportOrder::query()->where('task_id', $taskId)
                ->first();
            $this->assertEquals($res->order_ids[0], $arrData['commodity1']->id);
            // 获取导出订单信息 - 成功
            $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
                ->get('/async-excel-writer-task-get-data?' . http_build_query([
                    'taskId' => $taskId, 'exportExcel' => true,
                    'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => 80000
                ]));
            $this->assertEquals(200, $response->getStatusCode());
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);

            $this->assertEquals(3, count($responseArray['data']));//2个产品 3个储位
            $this->assertEquals('continue', $responseArray['state']);
            //获取导出订单信息 - 获取完成 应该返回 end
            $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
                ->get('/async-excel-writer-task-get-data?' . http_build_query([
                    'taskId' => $taskId, 'exportExcel' => true,
                    'identifying' => 'AsyncTask', 'getExportList' => true, 'UserId' => 80000
                ]));
            $this->assertEquals(200, $response->getStatusCode());
            $responseContent2 = $response->getContent();
            $responseArray2 = json_decode($responseContent2, true);
            $this->assertEquals('end', $responseArray2['state']);
        }
    }

    /**
     * @return void
     */
    public function testBatch()
    {
        $warehouse = factory(Warehouse::class)->create();
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);
        $commodity = factory(Commodity::class)->create();
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $warehousesStorageCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $warehouse->id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'box_id' => $box1->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'perPage' => '15',
                    'page' => '1',
                ),
            1 =>
                array(
                    'warehouseId' => $warehouse->id,
                    'perPage' => '15',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-commodities/372563014131519488/batch
             * method = GET
             * body = [{"perPage":"15","page":"1"},{"warehouseId":"3","perPage":"15","page":"1"}]
             */
            $response = $this->json('GET', 'home/warehouse-commodities/' . $warehousesStorageCommodity->commodity_id . '/batch', $body);
            $response->assertStatus(200);
        }
    }
}

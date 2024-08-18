<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Audit;
use App\BackendTask;
use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }


    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => '8005002192',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
            2 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => '8159500006',
                    'warehouseId' => '2',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
            3 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => 80000,
                    'barCode' => '8281500045',
                    'queryBarcode' => '8281500045',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-commodities
             * method = GET
             * body = [{"perPage":"50","page":"1","search":{"containerId":null}},{"perPage":"50","page":"1","barCode":"8005002192","search":{"containerId":null}},{"perPage":"50","page":"1","barCode":"8159500006","warehouseId":"2","search":{"containerId":null}},{"perPage":"50","page":"1","userId":null,"barCode":"8281500045","queryBarcode":"8281500045","search":{"containerId":null}}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', $body);
            $response->assertStatus(200);
        }
    }


    public function factoryContainerAndBatchByStorageArea($commodity, $area)
    {
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => $area,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'storage_area' => $area,
            'warehouse_id' => 1,
            'released_at' => null
        ]);
        return $container;
    }

    /**
     * 本文件下的 testIndex 方法没有构造数据
     * 所以请求的 index 是空数据
     * 所以新建一个 testIndexReal 方法测试库存查询列表页
     * @group ExcelExport
     */
    public function testIndexReal()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0
        ]);
        $containerRack = $this->factoryContainerAndBatchByStorageArea($commodity, Warehouse::AREA_RACK);
        $containerStack = $this->factoryContainerAndBatchByStorageArea($commodity, Warehouse::AREA_STACK);
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', [
            'barCode' => $commodity->barCode,
        ]);
        $response->assertOk();
        $response->assertSee($commodity->id);

        // 测试筛选 区域 + 储位， 拿到的在库总数，依然是所有的库存
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', [
            'barCode' => $commodity->barCode,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $containerRack->container_id,
        ]);
        $response->assertOk();
        $data = $response->json('data.data.0');
        $this->assertEquals($data['in_stock_count'], 200);

        // 断言有流通区储位,和数量
        $this->assertEquals($data['container_rack']['id'], $containerRack->id);
        $this->assertEquals($data['container_rack']['total_mounted_count'], 100);

        // 测试导出
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', [
            'exportExcel' => true
        ]);
        $response->assertStatus(200);// 异步导出只返回状态
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
//        $response->assertDownload();
//        $expectedFileName = '仓库库存列表.csv';
//        $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFileName . '"');
        // 应当能看到流通区储位和库存
//        $response->assertSee($containerRack->container_id);
//        $response->assertSee(100);
//
//        // 应当能看到密集区储位 和 库存
//        $response->assertSee($containerStack->container_id);
    }

    public function testContainers()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0
        ]);

        $containerRack = $this->factoryContainerAndBatchByStorageArea($commodity, Warehouse::AREA_RACK);
        $containerStack = $this->factoryContainerAndBatchByStorageArea($commodity, Warehouse::AREA_STACK);
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities/containers', [
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $data = $response->json('data');
        $this->assertEquals($data['container_rack']['id'], $containerRack->id);
        $this->assertEquals($data['container_stack'][0]['id'], $containerStack->id); //密集区储位为数组
    }

    public function testUpdateContainer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $response = $this->adminSignIn()->post(route('admin.warehouse-commodities.update-container', [
            'id' => $container->id
        ]), [
            'maxcount' => 12345,
        ]);
        $response->assertOk();
        $container->refresh();
        $this->assertEquals(12345, $container->maxcount);

        // 测试大宗储位 maxcount 修改
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkContainer = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
            'user_id' => $this->user->id,
        ]);
        $response = $this->adminSignIn()->post(route('admin.warehouse-commodities.update-container', [
            'id' => $bulkContainer->id
        ]), [
            'maxcount' => 54321,
        ]);
        $response->assertOk();
        $bulkContainer->refresh();
        $this->assertEquals(54321, $bulkContainer->maxcount);
    }
}

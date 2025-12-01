<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\Services\Internal\DataCompass\DataCompassService;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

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
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => $area,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'storage_area' => $area,
            'warehouse_id' => 1,
            'released_at' => null,
            'box_id' => $storageBox->id,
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
        $containerRack = $this->factoryContainerAndBatchByStorageArea($commodity, Warehouse::AREA_RACK);
        $containerStack = $this->factoryContainerAndBatchByStorageArea($commodity, Warehouse::AREA_STACK);
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', [
            'barCode' => $commodity->barCode,
        ]);
        $response->assertOk();
        $response->assertSee($commodity->id);

        // 测试筛选 区域 + 储位， 拿到的在库总数，依然是所有的库存
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', [
            'multiSkuOrBarCode' => $commodity->barCode,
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
        $this->mock(DataCompassService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getStorageCommodityInventoryLockNum')->withAnyArgs()->andReturn([]);
        });
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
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

    /**
     * @return void
     * @group testInventoryLockDetails
     */
    public function testInventoryLockDetails()
    {
        $this->mock(DataCompassService::class, function (MockInterface $mock) {
            $mock->shouldReceive('getInventoryLockDetails')->withAnyArgs()->andReturn([
                'code' => 200,
                'message' => '调用成功',
            ]);
        });

        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities/inventoryLockDetails', [
            'warehouseId' => 1,
        ]);
        $this->assertEquals(400, $response->getStatusCode());

        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities/inventoryLockDetails', [
            'warehouseId' => 1,
            'commodity_id' => 1,
            'storage_area' => 'stack',
            'container_id' => 1,
        ]);
        $response->isOk();
        $data = $response->json('data');
        $this->assertEquals(200, $data['code']);
    }

    /**
     * @return void
     * @group testUpdateContainer
     */
    public function testUpdateContainer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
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
    }
}

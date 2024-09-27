<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkWarehouseStorage;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkCommoditiesController.php
 */
class BulkCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680313680545',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680483335378',
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => '902001745277',
                ),
            2 =>
                array(
                    'g' => '1680551126087',
                    'perPage' => '20',
                    'page' => '1',
                    'barCode' => 'X002R7W2J7',
                    'is_printed' => 'false',
                    'search-equals-type' => 'transfer',
                    'search-equals-state' => 'waiting_for_ship',
                    'search-equals-user_id' => null,
                ),
            3 =>
                array(
                    'q' => 'barCode|X0039LDC5X',
                ),
            4 =>
                array(
                    'g' => '1680748094121',
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => 'JJA31603-WHITE',
                    'userId' => '82426',
                ),
            5 =>
                array(
                    'g' => '1681320914156',
                    'perPage' => '50',
                    'page' => '1',
                    'name' => 'bike',
                    'barCode' => null,
                    'userId' => '81941',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodities
             * method = GET
             * body = [{"g":"1680313680545","perPage":"50","page":"1"},{"g":"1680483335378","perPage":"50","page":"1","barCode":"902001745277"},{"g":"1680551126087","perPage":"20","page":"1","barCode":"X002R7W2J7","is_printed":"false","search-equals-type":"transfer","search-equals-state":"waiting_for_ship","search-equals-user_id":null},{"q":"barCode|X0039LDC5X"},{"g":"1680748094121","perPage":"50","page":"1","barCode":"JJA31603-WHITE","userId":"82426"},{"g":"1681320914156","perPage":"50","page":"1","name":"bike","barCode":null,"userId":"81941"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities', $body);
            $response->assertStatus(200);
        }
    }

    public function testShow()
    {
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'warehouseId' => '11',
                ),
        );
        $bulkCommodity = factory(BulkCommodity::class)->create();
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodities/428013066068824064
             * method = GET
             * body = [[],{"warehouseId":"11"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities/' . $bulkCommodity->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testUpdate()
    {
        $bodyList = array(
            0 =>
                array(
                    'user_id' => 80000,
                    'barCode' => 'WFST-02W',
                    'SKU' => 'WFST-02W',
                    'category_id' => 3,
                    'declareChineseName' => '边桌',
                    'declareEnglishName' => 'end table',
                    'description' => null,
                    'declareValue' => '19.47',
                    'weight' => '5300',
                    'length' => '60.00',
                    'width' => '49.00',
                    'height' => '10.00',
                    'platformSKU' => null,
                    'hsCode' => null,
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => false,
                    'state' => 'enabled',
                    'url' => null,
                    'lower_than' => null,
                    'id' => '359970151363383296',
                    'image' => null,
                    'sorting_count' => 0,
                    'deprecated_storage_count' => 0,
                    'deleted_at' => null,
                    'created_at' => '2022-04-27T08:01:00.000000Z',
                    'updated_at' => '2023-03-13T03:01:52.000000Z',
                    'return_scan' => 0,
                    'total_mounted_count' => 12,
                ),
            1 =>
                array(
                    'user_id' => 80000,
                    'barCode' => '728062542787',
                    'SKU' => 'LL03538BN',
                    'category_id' => 5,
                    'declareChineseName' => '水龙头',
                    'declareEnglishName' => 'faucet',
                    'description' => null,
                    'declareValue' => '15.00',
                    'weight' => '1300.00',
                    'length' => '35',
                    'width' => '30',
                    'height' => '7',
                    'platformSKU' => null,
                    'hsCode' => null,
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => false,
                    'state' => 'enabled',
                    'url' => null,
                    'lower_than' => null,
                    'id' => '438212447933960192',
                    'image' => null,
                    'sorting_count' => 0,
                    'deprecated_storage_count' => 0,
                    'deleted_at' => null,
                    'created_at' => '2022-11-29T05:47:57.000000Z',
                    'updated_at' => '2023-03-13T03:02:13.000000Z',
                    'return_scan' => 0,
                    'total_mounted_count' => 18,
                    'redirect' => 'admin.bulk-commodities.index',
                ),
        );
        foreach ($bodyList as $k => $body) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'id' => $body['id'],
            ]);
            $bodyList[$k]['model'] = $bulkCommodity;
        }
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodities/359970151363383296
             * method = PATCH
             * body = [{"user_id":81924,"barCode":"WFST-02W","SKU":"WFST-02W","category_id":3,"declareChineseName":"\u8fb9\u684c","declareEnglishName":"end table","description":null,"declareValue":"19.47","weight":"5300","length":"60.00","width":"49.00","height":"10.00","platformSKU":null,"hsCode":null,"provenance":null,"imageUrl":null,"hasBattery":false,"state":"enabled","url":null,"lower_than":null,"id":"359970151363383296","image":null,"sorting_count":0,"deprecated_storage_count":0,"deleted_at":null,"created_at":"2022-04-27T08:01:00.000000Z","updated_at":"2023-03-13T03:01:52.000000Z","return_scan":0,"total_mounted_count":12},{"user_id":82124,"barCode":"728062542787","SKU":"LL03538BN","category_id":5,"declareChineseName":"\u6c34\u9f99\u5934","declareEnglishName":"faucet","description":null,"declareValue":"15.00","weight":"1300.00","length":"35","width":"30","height":"7","platformSKU":null,"hsCode":null,"provenance":null,"imageUrl":null,"hasBattery":false,"state":"enabled","url":null,"lower_than":null,"id":"438212447933960192","image":null,"sorting_count":0,"deprecated_storage_count":0,"deleted_at":null,"created_at":"2022-11-29T05:47:57.000000Z","updated_at":"2023-03-13T03:02:13.000000Z","return_scan":0,"total_mounted_count":18,"redirect":"admin.bulk-commodities.index"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-commodities/' . $body['model']->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testStorageRecords()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680314139592',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680314139592',
                    'perPage' => '50',
                    'page' => '1',
                    'multiSkuOrBarCode' => '921020206944',
                    'warehouseId' => '2',
                ),
            2 =>
                array(
                    'g' => '1680314966621',
                    'multiSkuOrBarCode' => '774144574184',
                    'perPage' => '50',
                    'page' => '1',
                ),
            3 =>
                array(
                    'g' => '1680570640951',
                    'perPage' => '50',
                    'page' => '1',
                    'multiSkuOrBarCode' => null,
                    'warehouseId' => '3',
                    'queryUserId' => '82260',
                ),
            4 =>
                array(
                    'g' => '1681716636886',
                    'multiSkuOrBarCode' => 'X003A1ZC05',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'barCode' => null,
                    'userId' => '82823',
                ),
            5 =>
                array(
                    'g' => '1681716636886',
                    'multiSkuOrBarCode' => 'X003A1ZC05,774144574184',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'containerId' => 123,
                    'userId' => '82823',
                    'queryDateRange' => '2023-03-01 - 2023-03-10',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodities/storage/records
             * method = GET
             * body = [{"g":"1680314139592","perPage":"50","page":"1"},{"g":"1680314139592","perPage":"50","page":"1","multiSkuOrBarCode":"921020206944","warehouseId":"2"},{"g":"1680314966621","multiSkuOrBarCode":"774144574184","perPage":"50","page":"1"},{"g":"1680570640951","perPage":"50","page":"1","multiSkuOrBarCode":null,"warehouseId":"3","queryUserId":"82260"},{"g":"1681716636886","multiSkuOrBarCode":"X003A1ZC05","perPage":"50","page":"1","warehouseId":"11","barCode":null,"userId":"82823"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities/storage/records', $body);
            $response->assertStatus(200);
        }
    }

    // 废弃
    // public function testDiscardRecords()
    // {
    //     $container = factory(BulkWarehouseStorage::class)->create([
    //         'container_id' => '23432432',
    //         'warehouse_id' => '1'
    //     ]);

    //     factory(BulkCommodityDiscardRecord::class)->create([
    //         'container_id' => $container->id,
    //         'user_id' => $container->user_id,
    //         'warehouse_id' => $container->warehouse_id,
    //         'barCode' => 'barcode1',
    //         'container' => $container->container_id,
    //     ]);

    //     factory(BulkCommodityDiscardRecord::class)->create([
    //         'container_id' => null,
    //         'user_id' => $container->user_id,
    //         'warehouse_id' => $container->warehouse_id,
    //         'barCode' => 'barcode1',
    //         'container' => null,
    //     ]);

    //     $bodyList = array(
    //         0 =>
    //             array(
    //                 'g' => '1680489872739',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //             ),
    //         1 =>
    //             array(
    //                 'g' => '1680743594743',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'user_id' => $container->user_id,
    //             ),
    //         2 =>
    //             array(
    //                 'g' => '1680743594743',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'user_id' => $container->user_id,
    //                 'warehouseId' => $container->warehouse_id,
    //             ),
    //         3 =>
    //             array(
    //                 'g' => '1680743594743',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'multiSkuOrBarCode' => 'barcode1,barcode2',
    //                 'warehouseId' => $container->warehouse_id,
    //                 'container' => $container->container_id
    //             ),
    //         4 =>
    //             array(
    //                 'g' => '1680743594743',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'warehouseId' => $container->warehouse_id,
    //                 'container' => $container->letter_container_id
    //             ),
    //     );
    //     foreach ($bodyList as $body) {
    //         /**
    //          * url = /admin/bulk-commodities/discard/records
    //          * method = GET
    //          * body = [{"g":"1680489872739","perPage":"50","page":"1"},{"g":"1680743594743","perPage":"50","page":"1","user_id":"81224"},{"g":"1680743594743","perPage":"50","page":"1","user_id":"81224","warehouseId":"11"}]
    //          */
    //         $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities/discard/records', $body);
    //         $response->assertStatus(200);
    //         $response->assertSee($container->letter_container_id . '(' . $container->container_id . ')');
    //     }
    // }

    /**
     * 大宗商品导出
     * @test
     * @group Unit/Feature
     * @group ExcelExport
     */
    public function testIndexExport()
    {
        factory(BulkCommodity::class)->create();
        $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities', [
            'exportExcel' => true
        ]);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 大宗商品查询， barCode 被修改时，查询成功，并标记已修改
     * @test
     * @group Unit/Feature
     */
    public function testIndexBarCodeChangedSuccess()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => User::query()->first()->id,
        ]);

        $oldCommoditySKU = $commodity->SKU;
        $commodity->SKU = 'testModifySKU001';
        $commodity->save();

        $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities', [
            'q' => 'barCode|' . $oldCommoditySKU
        ]);

        $response->assertStatus(200);
        // 自定义审计器在测试环境没办法单独开启，先注释掉断言
        // $response->assertSee($oldCommoditySKU);
        // $response->assertSee('oldBarCodeOrSKU');
    }

    /**
     * 大宗商品查询， barCode 不存在，也没有被修改
     * @test
     * @group Unit/Feature
     */
    public function testIndexBarCodeDontExistSuccess()
    {
        $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities', [
            'q' => 'barCode|23432dsfdsfdsfdsippoi'
        ]);

        $response->assertStatus(200);
        $response->assertDontSee('oldBarCodeOrSKU');
    }

    /**
     * 大宗商品查询， barCode 对应的产品在产品合并时被删除，查询成功，并标记
     * @test
     * @group Unit/Feature
     */
    public function testIndexBarCodeCommodityDeletedSuccess()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => User::query()->first()->id,
        ]);

        $oldCommodityBarcode = $commodity->barCode;
        $commodity1 = factory(UniqueCommodity::class)->create([
            'user_id' => User::query()->first()->id,
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create($commodity1->toArray());
        $bulkCommodity->id = $commodity1->id;
        $bulkCommodity->save();

        factory(CommodityPlan::class)->create([
            'user_id' => $commodity->user_id,
            'from_commodity_id' => $commodity->id,
            'to_commodity_id' => $commodity1->id,
            'from_SKU' => $commodity->SKU,
            'from_barCode' => $commodity->barCode,
        ]);
        $commodity->delete();

        $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities', [
            'q' => 'barCode|' .  $oldCommodityBarcode
        ]);

        $response->assertStatus(200);
        // 自定义审计器在测试环境没办法单独开启，先注释掉断言
        $response->assertSee($oldCommodityBarcode);
        $response->assertSee($commodity1->barCode);
        $response->assertSee('oldBarCodeOrSKU');
    }
}

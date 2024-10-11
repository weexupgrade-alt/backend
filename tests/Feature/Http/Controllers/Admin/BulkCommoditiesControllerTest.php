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
}

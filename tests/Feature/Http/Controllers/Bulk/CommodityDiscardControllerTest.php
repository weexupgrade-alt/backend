<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/CommodityDiscardController.php
 */
// 废弃
class CommodityDiscardControllerTest extends FeatureTestCase
{
    // use DatabaseTransactions;


    // public function setUp(): void
    // {
    //     parent::setUp();
    //     $this->seed(TestingSeeder::class);
    //     $this->mockUserPanel([]);
    //     $userInfo = User::where(['id' => 80000])->first();
    //     $this->signIn($userInfo);
    // }

    // /**
    //  * @return void
    //  */
    // public function testIndex()
    // {
    //     $bodyList = array(
    //         0 =>
    //             array(
    //                 'g' => '1680602637030',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //             ),
    //         1 =>
    //             array(
    //                 'g' => '1681183972115',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'state' => '2',
    //             ),
    //         2 =>
    //             array(
    //                 'g' => '1681183978814',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'state' => '2',
    //                 'warehouseId' => '2',
    //             ),
    //         3 =>
    //             array(
    //                 'g' => '1681740957124',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'state' => '1',
    //                 'warehouseId' => '11',
    //                 'multiSkuOrBarCode' => 'sku1',
    //             ),
    //         4 =>
    //             array(
    //                 'multiSkuOrBarCode' => 'sku1,skuk2',
    //             ),
    //     );
    //     foreach ($bodyList as $body) {
    //         /**
    //          * url = /bulk-service/commodity-discard
    //          * method = GET
    //          * body = [{"g":"1680602637030","perPage":"50","page":"1"},{"g":"1681183972115","perPage":"50","page":"1","state":"2"},{"g":"1681183978814","perPage":"50","page":"1","state":"2","warehouseId":"2"},{"g":"1681740957124","perPage":"50","page":"1","state":"1","warehouseId":"11"}]
    //          */
    //         $response = $this->json('GET', 'bulk-service/commodity-discard', $body);
    //         $response->assertStatus(200);
    //     }
    // }

    // /**
    //  * @return void
    //  */
    // public function testCreate()
    // {
    //     $userId = 80000;
    //     $warehouseId = 1;
    //     $bulkCommodity = factory(BulkCommodity::class)->create();
    //     $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
    //         'warehouse_id' => $warehouseId,
    //         'type' => BulkWarehouseStorage::TYPE_BOX,
    //         'user_id' => $userId,
    //         'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
    //         'storage_area' => Warehouse::AREA_RACK,
    //         'commodity_id' => $bulkCommodity->id,
    //         'is_transport' => false,
    //     ]);
    //     $bulkStorageBox = factory(BulkStorageBox::class)->create([
    //         'container_id' => $bulkWarehouseStorage->id,
    //     ]);
    //     factory(BulkStorageBoxItem::class)->create([
    //         'box_id' => $bulkStorageBox->id,
    //         'commodity_id' => $bulkCommodity->id,
    //         'mounted_count' => 1,
    //     ]);
    //     $bodyList = array(
    //         0 =>
    //             array(
    //                 'total_mounted_count' => 1,
    //                 'count' => '1',
    //                 'commodityId' => $bulkCommodity->id,
    //             ),
    //     );
    //     foreach ($bodyList as $body) {
    //         /**
    //          * url = /bulk-service/commodity-discard
    //          * method = POST
    //          * body = [{"total_mounted_count":28,"count":"28","commodityId":"349939915884204032"}]
    //          */
    //         $response = $this->json('POST', 'bulk-service/commodity-discard', $body);
    //         $response->assertStatus(200);
    //     }
    // }

    // /**
    //  * @return void
    //  */
    // public function testConfirm()
    // {
    //     $bulkCommodity = factory(BulkCommodity::class)->create();
    //     $bulkCommodityDiscard = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'user_id' => 80000,
    //         'count' => 1,
    //         'warehouse_id' => 1,
    //     ]);

    //     $container = factory(BulkWarehouseStorage::class)->create([
    //         'warehouse_id' => 1,
    //         'type' => BulkWarehouseStorage::TYPE_BOX,
    //         'user_id' => $bulkCommodity->user_id,
    //         'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
    //         'storage_area' => Warehouse::AREA_RACK,
    //         'commodity_id' => $bulkCommodity->id,
    //         'is_transport' => false,
    //     ]);
    //     $bulkStorageBox = factory(BulkStorageBox::class)->create([
    //         'container_id' => $container->id,
    //     ]);
    //     $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
    //         'container_id' => $container->container_id,
    //         'box_id' => $bulkStorageBox->id,
    //         'commodity_id' => $bulkCommodity->id,
    //         'mounted_count' => 1,
    //         'count' => 1,
    //         'put_on_at' => now()->addDays(-1),
    //         'storage_area' => Warehouse::AREA_RACK,
    //     ]);

    //     $container->take_batch_id = $bulkStorageBoxItem->id;
    //     $container->take_batch_time = $bulkStorageBoxItem->put_on_at;
    //     $container->save();

    //     // 因为这里是 mock 的 BulkStorageBoxItem 需要给 BulkCommodityWarehouse 也增加对应的数量
    //     $bulkCommodity->addWarehouseMountedCount(2, 1);

    //     $bodyList = array(
    //         0 =>
    //             array(),
    //     );
    //     foreach ($bodyList as $body) {
    //         /**
    //          * url = /bulk-service/commodity-discard/confirm/12
    //          * method = PUT
    //          * body = [[]]
    //          */
    //         $response = $this->json('PUT', 'bulk-service/commodity-discard/confirm/' . $bulkCommodityDiscard->id, $body);
    //         $response->assertStatus(200);
    //     }
    // }

    // /**
    //  * @return void
    //  */
    // public function testUpdate()
    // {
    //     $bodyList = array(
    //         0 =>
    //             array(
    //                 'commodity' =>
    //                     array(
    //                         'id' => 97427,
    //                         'SKU' => 'YY-TY902R',
    //                         'barCode' => 'X0031DPN4R',
    //                         'declareEnglishName' => 'toy gun',
    //                         'declareChineseName' => '玩具',
    //                         'description' => null,
    //                         'declareValue' => '5.00',
    //                         'weight' => '400.00',
    //                         'width' => '18.00',
    //                         'height' => '5.00',
    //                         'length' => '25.00',
    //                         'platformSKU' => null,
    //                         'hsCode' => '9503006000',
    //                         'provenance' => null,
    //                         'hasBattery' => false,
    //                         'state' => 'enabled',
    //                         'image' => 'bulk-commodities/2022/02/36a6bb84-1be7-451d-a7e9-64b499de776e',
    //                         'url' => null,
    //                         'category_id' => null,
    //                         'sorting_count' => 0,
    //                         'user_id' => 82485,
    //                         'deprecated_storage_count' => 0,
    //                         'deleted_at' => null,
    //                         'created_at' => '2021-10-14T04:44:58.000000Z',
    //                         'updated_at' => '2023-03-12T07:19:11.000000Z',
    //                         'lower_than' => null,
    //                         'return_scan' => 1,
    //                         'total_mounted_count' => 3,
    //                         'imageUrl' => 'https://cdn-assets.iannil.net//bulk-commodities/2022/02/36a6bb84-1be7-451d-a7e9-64b499de776e',
    //                     ),
    //                 'count' => '0',
    //             ),
    //     );
    //     foreach ($bodyList as $body) {
    //         $bulkCommodity = factory(BulkCommodity::class)->create();
    //         $bulkCommodityDiscard = factory(BulkCommodityDiscard::class)->create([
    //             'commodity_id' => $bulkCommodity->id,
    //             'user_id' => 80000,
    //             'warehouse_id' => 1,
    //         ]);
    //         /**
    //          * url = /bulk-service/commodity-discard/37
    //          * method = PATCH
    //          * body = [{"commodity":{"id":97427,"SKU":"YY-TY902R","barCode":"X0031DPN4R","declareEnglishName":"toy gun","declareChineseName":"\u73a9\u5177","description":null,"declareValue":"5.00","weight":"400.00","width":"18.00","height":"5.00","length":"25.00","platformSKU":null,"hsCode":"9503006000","provenance":null,"hasBattery":false,"state":"enabled","image":"bulk-commodities\/2022\/02\/36a6bb84-1be7-451d-a7e9-64b499de776e","url":null,"category_id":null,"sorting_count":0,"user_id":82485,"deprecated_storage_count":0,"deleted_at":null,"created_at":"2021-10-14T04:44:58.000000Z","updated_at":"2023-03-12T07:19:11.000000Z","lower_than":null,"return_scan":1,"total_mounted_count":3,"imageUrl":"https:\/\/cdn-assets.iannil.net\/\/bulk-commodities\/2022\/02\/36a6bb84-1be7-451d-a7e9-64b499de776e"},"count":"0"}]
    //          */
    //         $response = $this->json('PATCH', 'bulk-service/commodity-discard/' . $bulkCommodityDiscard->id, $body);
    //         $response->assertStatus(200);
    //     }
    // }
}

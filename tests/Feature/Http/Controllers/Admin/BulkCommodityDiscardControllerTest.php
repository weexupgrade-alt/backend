<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\BulkStorageHistory;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkCommodityDiscardController.php
 */
// 废弃
class BulkCommodityDiscardControllerTest extends FeatureTestCase
{
    // use DatabaseTransactions;


    // public function setUp(): void
    // {
    //     parent::setUp();
    //     $this->seed(TestingSeeder::class);
    //     $this->mockUserPanel([]);
    //     $this->mockDispatch([]);
    // }

    // public function testIndex()
    // {
    //     $bodyList = array(
    //         0 =>
    //             array(
    //                 'g' => '1681434658123',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //             ),
    //         1 =>
    //             array(
    //                 'g' => '1681913118245',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'multiSkuOrBarCode' => 'barcode1',
    //                 'warehouseId' => '11',
    //             ),
    //         2 =>
    //             array(
    //                 'g' => '1681913118245',
    //                 'perPage' => '50',
    //                 'page' => '1',
    //                 'warehouseId' => '11',
    //                 'multiSkuOrBarCode' => 'barcode1,barcode2',
    //                 'userId' => '81001',
    //             ),
    //         3 =>
    //             array(
    //                 'multiSkuOrBarCode' => '',
    //             ),
    //         4 =>
    //             array(
    //                 'multiSkuOrBarCode' => null,
    //             ),
    //     );
    //     foreach ($bodyList as $body) {
    //         /**
    //          * url = /admin/bulk-commodity-discard
    //          * method = GET
    //          * body = [{"g":"1681434658123","perPage":"50","page":"1"},{"g":"1681913118245","perPage":"50","page":"1","warehouseId":"11"}]
    //          */
    //         $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodity-discard?multiSkuOrBarCode=', $body);
    //         $response->assertStatus(200);
    //     }
    // }

    // public function testFinish()
    // {
    //     $bodyList = array(
    //         0 =>
    //             array(),
    //     );
    //     $commodity = factory(BulkCommodity::class)->create();
    //     // 构造仓储货物
    //     $storageArea = Warehouse::AREA_RACK;
    //     $container = factory(BulkWarehouseStorage::class)->create([
    //         'type' => BulkWarehouseStorage::TYPE_BOX,
    //         'is_transport' => false,
    //         'user_id' => $commodity->user_id,
    //         'commodity_id' => $commodity->id,
    //         'storage_area' => $storageArea,
    //         'warehouse_id' => 1,
    //         'is_transport' => false,
    //     ]);

    //     factory(BulkStorageHistory::class)->create([
    //         'released_at' => null,
    //         'user_id' => $commodity->user_id,
    //         'container_id' => $container->id,
    //     ]);

    //     $box = factory(BulkStorageBox::class)->create([
    //         'container_id' => $container->id
    //     ]);

    //     $batch = factory(BulkStorageBoxItem::class)->create([
    //         'count' => 1,
    //         'mounted_count' => 1,
    //         'user_id' => 80000,
    //         'commodity_id' => $commodity->id,
    //         'container_id' => $container->container_id,
    //         'warehouse_id' => 1,
    //         'released_at' => null,
    //         'storage_area' => $storageArea,
    //         'box_id' => $box->id
    //     ]);
    //     $container->take_batch_id = $batch->id;
    //     $container->take_batch_time = $batch->put_on_at;
    //     $container->save();

    //     factory(BulkCommodityWarehouse::class)->create([
    //         'commodity_id' => $commodity->id,
    //         'warehouse_id' => 1,
    //         'sorting_count' => 0
    //     ]);

    //     factory(WarehouseCommoditiesArea::class)->create([
    //         'commodity_id' => $commodity->id,
    //         'warehouse_id' => 1,
    //         'storage_area' => $storageArea,
    //     ]);

    //     $commodityWarehouse = $commodity->commodityWarehouse(1);
    //     $commodityWarehouse->total_mounted_count = 1;
    //     $commodityWarehouse->save();

    //     $bulkCommodityDiscard = factory(BulkCommodityDiscard::class)->create([
    //         'commodity_id' => $commodity->id,
    //         'user_id' => $commodity->user_id,
    //         'warehouse_id' => 1,
    //         'state' => BulkCommodityDiscard::STATE_DRAFT,
    //         'count' => 1,
    //     ]);
    //     $bulkCommodityDiscard->confirm();
    //     foreach ($bodyList as $body) {
    //         /**
    //          * url = /admin/bulk-commodity-discard/finish/19
    //          * method = PUT
    //          * body = [[]]
    //          */
    //         $response = $this->adminSignIn()->json('PUT', 'admin/bulk-commodity-discard/finish/' . $bulkCommodityDiscard->id, $body);
    //         $response->assertStatus(200);
    //     }
    // }
}

<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\BulkStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkCommodityDiscardController.php
 */
class BulkCommodityDiscardControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockDispatch([]);
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1681434658123',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1681913118245',
                    'perPage' => '50',
                    'page' => '1',
                    'multiSkuOrBarCode' => 'barcode1',
                    'warehouseId' => '11',
                ),
            2 =>
                array(
                    'g' => '1681913118245',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'multiSkuOrBarCode' => 'barcode1,barcode2',
                    'userId' => '81001',
                ),
            3 =>
                array(
                    'multiSkuOrBarCode' => '',
                ),
            4 =>
                array(
                    'multiSkuOrBarCode' => null,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodity-discard
             * method = GET
             * body = [{"g":"1681434658123","perPage":"50","page":"1"},{"g":"1681913118245","perPage":"50","page":"1","warehouseId":"11"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodity-discard?multiSkuOrBarCode=', $body);
            $response->assertStatus(200);
        }
    }

    public function testFinish()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $commodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
        ]);
        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null
        ]);
        $bulkCommodityDiscard = factory(BulkCommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
            'state' => BulkCommodityDiscard::STATE_CONFIRM,
            'count' => 1,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodity-discard/finish/19
             * method = PUT
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PUT', 'admin/bulk-commodity-discard/finish/' . $bulkCommodityDiscard->id, $body);
            $response->assertStatus(200);
        }
    }
}

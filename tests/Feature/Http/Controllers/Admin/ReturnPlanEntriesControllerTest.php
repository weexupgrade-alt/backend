<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntryBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnPlanEntriesController.php
 */
class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testShowBox()
    {
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/box/485197200037646336
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/box/' . $returnPlanEntryBox->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSearch()
    {
        $bodyList = array(
            0 =>
                array(
                    'query1' => '2440060286',
                    'query2' => '2440060286',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/search
             * method = GET
             * body = [{"query1":"2440060286","query2":"2440060286"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testList()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680438516185',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680590803514',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '82285',
                ),
            2 =>
                array(
                    'g' => '1680602601019',
                    'perPage' => '50',
                    'page' => '1',
                    'queryTrackingNo' => null,
                    'queryUserId' => '82644',
                ),
            3 =>
                array(
                    'g' => '1681373256608',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => 12313,
                    'queryTrackingNo' => '1Z04W6749032038798',
                    'warehouseId' => '11',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/list
             * method = GET
             * body = [{"g":"1680438516185","perPage":"50","page":"1"},{"g":"1680590803514","perPage":"50","page":"1","queryUserId":"82285"},{"g":"1680602601019","perPage":"50","page":"1","queryTrackingNo":null,"queryUserId":"82644"},{"g":"1681373256608","perPage":"50","page":"1","queryUserId":null,"queryTrackingNo":"1Z04W6749032038798","warehouseId":"11"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/list', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testWarehousePlan()
    {
        $this->mockMessageServer();
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'barcode' => 'X0039LDC5X',
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create();
        $warehouseId = 1;
        $isTruck = true;
        $tracking = "2440060286";
        $barcodes = array(
            0 =>
                array(
                    'barcode' => $bulkCommodity->barcode,
                    'count' => 22,
                    'height' => '14.00',
                    'length' => '90.00',
                    'width' => '48.00',
                    'weight' => '10500.00',
                    'return_scan' => 1,
                ),
        );
        $unExistBarcodes = [];
        $warehouseBox = BulkWarehouseBox::build(
            $barcodes,
            $warehouseId,
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $tracking,
            $unExistBarcodes,
            $isTruck
        );
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_TRUCK,
            'source' => $warehouseBox->sourceFrom(),
            'user_id' => null
        ]);
        $this->mock('dispatch_service', function (MockInterface $mock) use ($bulkWarehouseStorage) {
            $mock->shouldReceive('getBulkStorage')->withAnyArgs()->andReturn([
                ['container_id' => $bulkWarehouseStorage->container_id]
            ]);
            $mock->shouldReceive('bulkStorageHold')->withAnyArgs();
        });
        $bodyList = array(
            0 =>
                array(
                    'isTruck' => $isTruck,
                    'isInboundFirst' => false,
                    'tracking' => $tracking,
                    'barcodes' => $barcodes,
                    'unExistBarcodes' => $unExistBarcodes
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/warehouse
             * method = PATCH
             * body = [{"isTruck":true,"isInboundFirst":false,"tracking":"2440060286","barcodes":[{"barcode":"X0039LDC5X","count":22,"height":"14.00","length":"90.00","width":"48.00","weight":"10500.00","return_scan":1}],"unExistBarcodes":[]}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/return-plan-entries/warehouse', $body);
            $response->assertStatus(200);
        }
    }
}

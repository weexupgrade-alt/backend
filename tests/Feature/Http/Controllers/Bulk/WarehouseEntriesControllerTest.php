<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\User;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/WarehouseEntriesController.php
 */
class WarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    public function testBatchStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                    'file' =>
                        array(),
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->json('POST', 'bulk-service/warehouse-entries/batch-create', $body);
            $response->assertStatus(422);
        }
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'state' => 'draft',
                    'g' => '1680311151437',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'state' => 'user_shipping',
                    'g' => '1680311151437',
                    'perPage' => '50',
                    'page' => '1',
                ),
            2 =>
                array(
                    'state' => 'on_shelves',
                    'g' => '1680311154016',
                    'perPage' => '50',
                    'page' => '1',
                ),
            3 =>
                array(
                    'state' => 'on_shelves',
                    'g' => '1680502528641',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => 'BA817642212050001',
                ),
            4 =>
                array(
                    'state' => 'draft',
                    'g' => '1680839378389',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => null,
                    'entryType' => 'full',
                ),
            5 =>
                array(
                    'state' => 'draft',
                    'g' => '1680839378389',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => null,
                    'entryType' => 'full',
                    'warehouseId' => '2',
                ),
            6 =>
                array(
                    'state' => 'deleted',
                    'g' => '1681183920982',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries
             * method = GET
             * body = [{"state":"draft","g":"1680311151437","perPage":"50","page":"1"},{"state":"user_shipping","g":"1680311151437","perPage":"50","page":"1"},{"state":"on_shelves","g":"1680311154016","perPage":"50","page":"1"},{"state":"on_shelves","g":"1680502528641","perPage":"50","page":"1","entryId":"BA817642212050001"},{"state":"draft","g":"1680839378389","perPage":"50","page":"1","entryId":null,"entryType":"full"},{"state":"draft","g":"1680839378389","perPage":"50","page":"1","entryId":null,"entryType":"full","warehouseId":"2"},{"state":"deleted","g":"1681183920982","perPage":"50","page":"1"}]
             */
            $response = $this->json('GET', 'bulk-service/warehouse-entries', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $bulkWarehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'data' =>
                        array(
                            'isOfficialShipper' => false,
                            'entryType' => 'partly',
                            'trackingNumber' => '123456',
                            'boxes' =>
                                array(
                                    0 =>
                                        array(
                                            'box_id' => $bulkWarehouseEntryBox->id,
                                            'items' =>
                                                array(
                                                    0 =>
                                                        array(
                                                            'id' => $bulkCommodity->id,
                                                            'count' => 12,
                                                        ),
                                                ),
                                        ),
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries
             * method = POST
             * body = [{"data":{"isOfficialShipper":false,"entryType":"partly","trackingNumber":"123456","boxes":[{"box_id":1,"items":[{"id":"390078246768742400","count":12}]},{"box_id":2,"items":[{"id":"390078246768742400","count":12}]},{"box_id":3,"items":[{"id":"390078246768742400","count":12}]},{"box_id":4,"items":[{"id":"390078246768742400","count":12}]},{"box_id":5,"items":[{"id":"390078246768742400","count":12}]},{"box_id":6,"items":[{"id":"390078242880622592","count":12}]},{"box_id":7,"items":[{"id":"390078243144863744","count":12}]},{"box_id":8,"items":[{"id":"390078242628964352","count":6}]},{"box_id":9,"items":[{"id":"390078242628964352","count":6}]}]}}]
             */
            $response = $this->json('POST', 'bulk-service/warehouse-entries', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/481417803958718464
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'bulk-service/warehouse-entries/' . $warehouseEntry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        $bulkWarehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'data' =>
                        array(
                            'isOfficialShipper' => true,
                            'isTransport' => false,
                            'entryType' => 'partly',
                            'trackingNumber' => '2023040315',
                            'commercialInvoiceUrl' => 'https://cdn-assets.iannil.net/commercial-invoices/2023/04/82770-1680505399004-入库单批量导入模板 (1).xlsx',
                            'packingListUrl' => 'https://cdn-assets.iannil.net/packing-lists/2023/04/82770-1680505403657-入库单批量导入模板 (1).xlsx',
                            'customsFileUrl' => 'https://cdn-assets.iannil.net/custom-files/2023/04/82770-1680505406617-入库单批量导入模板 (1).xlsx',
                            'remark' => null,
                            'boxes' =>
                                array(
                                    0 =>
                                        array(
                                            'box_id' => $bulkWarehouseEntryBox->id,
                                            'items' =>
                                                array(
                                                    0 =>
                                                        array(
                                                            'id' => $bulkCommodity->id,
                                                            'count' => 1,
                                                        ),
                                                ),
                                        ),
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/483529777236545536
             * method = PATCH
             * body = [{"data":{"isOfficialShipper":true,"isTransport":false,"entryType":"partly","trackingNumber":"2023040315","commercialInvoiceUrl":"https:\/\/cdn-assets.iannil.net\/commercial-invoices\/2023\/04\/82770-1680505399004-\u5165\u5e93\u5355\u6279\u91cf\u5bfc\u5165\u6a21\u677f (1).xlsx","packingListUrl":"https:\/\/cdn-assets.iannil.net\/packing-lists\/2023\/04\/82770-1680505403657-\u5165\u5e93\u5355\u6279\u91cf\u5bfc\u5165\u6a21\u677f (1).xlsx","customsFileUrl":"https:\/\/cdn-assets.iannil.net\/custom-files\/2023\/04\/82770-1680505406617-\u5165\u5e93\u5355\u6279\u91cf\u5bfc\u5165\u6a21\u677f (1).xlsx","remark":null,"boxes":[{"box_id":1,"items":[{"id":"483529148015448064","count":1}]},{"box_id":2,"items":[{"id":"483529148015448064","count":1}]},{"box_id":3,"items":[{"id":"483529148015448064","count":1}]},{"box_id":4,"items":[{"id":"483529148015448064","count":1}]},{"box_id":5,"items":[{"id":"483529148015448064","count":1}]},{"box_id":6,"items":[{"id":"483529148015448064","count":1}]},{"box_id":7,"items":[{"id":"483529148015448064","count":1}]},{"box_id":8,"items":[{"id":"483529148015448064","count":1}]},{"box_id":9,"items":[{"id":"483529148015448064","count":1}]},{"box_id":10,"items":[{"id":"483529148015448064","count":1}]},{"box_id":11,"items":[{"id":"483529148015448064","count":1}]},{"box_id":12,"items":[{"id":"483529148015448064","count":1}]},{"box_id":13,"items":[{"id":"483529148015448064","count":1}]},{"box_id":14,"items":[{"id":"483529148015448064","count":1}]},{"box_id":15,"items":[{"id":"483529148015448064","count":1}]},{"box_id":16,"items":[{"id":"483529148015448064","count":1}]},{"box_id":17,"items":[{"id":"483529148015448064","count":1}]},{"box_id":18,"items":[{"id":"483529148015448064","count":1}]},{"box_id":19,"items":[{"id":"483529148015448064","count":1}]},{"box_id":20,"items":[{"id":"483529148015448064","count":1}]},{"box_id":21,"items":[{"id":"483529148015448064","count":1}]},{"box_id":22,"items":[{"id":"483529148015448064","count":1}]},{"box_id":23,"items":[{"id":"483529148015448064","count":1}]},{"box_id":24,"items":[{"id":"483529148015448064","count":1}]},{"box_id":25,"items":[{"id":"483529148015448064","count":1}]},{"box_id":26,"items":[{"id":"483529148015448064","count":1}]},{"box_id":27,"items":[{"id":"483529148015448064","count":1}]},{"box_id":28,"items":[{"id":"483529148015448064","count":1}]},{"box_id":29,"items":[{"id":"483529148015448064","count":1}]},{"box_id":30,"items":[{"id":"483529148015448064","count":1}]},{"box_id":31,"items":[{"id":"483529148015448064","count":1}]},{"box_id":32,"items":[{"id":"483529148015448064","count":1}]},{"box_id":33,"items":[{"id":"483529148015448064","count":1}]},{"box_id":34,"items":[{"id":"483529148015448064","count":1}]},{"box_id":35,"items":[{"id":"483529148015448064","count":1}]},{"box_id":36,"items":[{"id":"483529148015448064","count":1}]},{"box_id":37,"items":[{"id":"483529148015448064","count":1}]},{"box_id":38,"items":[{"id":"483529148015448064","count":1}]},{"box_id":39,"items":[{"id":"483529148015448064","count":1}]},{"box_id":40,"items":[{"id":"483529148015448064","count":1}]},{"box_id":41,"items":[{"id":"483529148015448064","count":1}]},{"box_id":42,"items":[{"id":"483529148015448064","count":1}]},{"box_id":43,"items":[{"id":"483529148015448064","count":1}]},{"box_id":44,"items":[{"id":"483529148015448064","count":1}]},{"box_id":45,"items":[{"id":"483529148015448064","count":1}]},{"box_id":46,"items":[{"id":"483529148015448064","count":1}]},{"box_id":47,"items":[{"id":"483529148015448064","count":1}]},{"box_id":48,"items":[{"id":"483529148015448064","count":1}]},{"box_id":49,"items":[{"id":"483529148015448064","count":1}]},{"box_id":50,"items":[{"id":"483529148015448064","count":1}]}]}}]
             */
            $response = $this->json('PATCH', 'bulk-service/warehouse-entries/' . $warehouseEntry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/471963495760531456
             * method = DELETE
             * body = [[]]
             */
            $response = $this->json('DELETE', 'bulk-service/warehouse-entries/' . $warehouseEntry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeState()
    {
        $bodyList = array(
            0 =>
                array(
                    'event' => 'confirm_shipping',
                ),
        );
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/482079045476028416/change-state
             * method = PATCH
             * body = [{"event":"confirm_shipping"}]
             */
            $response = $this->json('PATCH', 'bulk-service/warehouse-entries/' . $warehouseEntry->id . '/change-state', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeStateEntryNotFound()
    {
        $response = $this->json('PATCH', 'bulk-service/warehouse-entries/232343243287978/change-state', [
            'event' => 'confirm'
        ]);
        $response->assertStatus(400);
        $response->assertSee('头程单不存在或已删除，不能执行该操作');
    }

    /**
     * @return void
     */
    public function testPrint()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/471206772925927424/print
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzExMTEwLCJleHAiOjE2ODAzOTc1MTAsIm5iZiI6MTY4MDMxMTExMCwianRpIjoieEhwT3pCMk54UHMzV0hscyIsInN1YiI6IjgyODQ4IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.jHFCN0njC7VtyE3z3ARVZEL__yrBNEI13zAbS6XK4ps","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'bulk-service/warehouse-entries/' . $warehouseEntry->id . '/print', $body);
            $response->assertStatus(200);
        }
    }

    public function testPrintWithErrorId()
    {
        $response = $this->json('GET', 'bulk-service/warehouse-entries/' . $this->faker->numberBetween(1, 9999999) . '/print');
        $response->assertStatus(404);
    }


    /**
     * @return void
     */
    public function testCountDetail()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680588336279',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/473751756900274176/count-tail
             * method = GET
             * body = [{"g":"1680588336279"}]
             */
            $response = $this->json('GET', 'bulk-service/warehouse-entries/' . $warehouseEntry->id . '/count-tail', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdateBeforeShipping()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => 80000,
        ]);
        $warehouseEntry->state = WarehouseEntry::STATE_CONFIRMED;
        $warehouseEntry->save();
        $bulkWarehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'isOfficialShipper' => false,
                    'isTransport' => false,
                    'entryType' => 'partly',
                    'trackingNumber' => '123456',
                    'commercialInvoiceUrl' => null,
                    'packingListUrl' => null,
                    'customsFileUrl' => null,
                    'remark' => null,
                    'boxes' =>
                        array(
                            0 =>
                                array(
                                    'box_id' => $bulkWarehouseEntryBox->id,
                                    'items' =>
                                        array(
                                            0 =>
                                                array(
                                                    'id' => $bulkCommodity->id,
                                                    'count' => 1,
                                                ),
                                        ),
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-entries/483534263753510912/update-before-shipping
             * method = PATCH
             * body = [{"isOfficialShipper":false,"isTransport":false,"entryType":"partly","trackingNumber":"123456","commercialInvoiceUrl":null,"packingListUrl":null,"customsFileUrl":null,"remark":null,"boxes":[{"box_id":1,"items":[{"id":"390078246768742400","count":12}]},{"box_id":2,"items":[{"id":"390078246768742400","count":12}]},{"box_id":3,"items":[{"id":"390078246768742400","count":12}]},{"box_id":4,"items":[{"id":"390078246768742400","count":12}]},{"box_id":5,"items":[{"id":"390078246768742400","count":12}]},{"box_id":6,"items":[{"id":"390078242880622592","count":12}]},{"box_id":7,"items":[{"id":"390078243144863744","count":12}]},{"box_id":8,"items":[{"id":"390078242628964352","count":6}]},{"box_id":9,"items":[{"id":"390078242628964352","count":6}]},{"box_id":10,"items":[{"id":"390078242628964352","count":6}]}]}]
             */
            $response = $this->json('PATCH', 'bulk-service/warehouse-entries/' . $warehouseEntry->id . '/update-before-shipping', $body);
            $response->assertStatus(200);
        }
    }
}

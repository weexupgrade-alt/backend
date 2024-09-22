<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/OutboundOrdersController.php
 */
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
    }

    /**
     * @return void
     */
    public function testBatchStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'type' => 'customer_label',
                    'language' => 'zh_CN',
                    'file' =>
                        array(),
                ),
            1 =>
                array(
                    'type' => 'bill_to_third',
                    'language' => 'zh_CN',
                    'file' =>
                        array(),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/batch-create
             * method = POST
             * body = [{"type":"customer_label","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNDg0MDMyLCJleHAiOjE2ODA1NzA0MzIsIm5iZiI6MTY4MDQ4NDAzMiwianRpIjoiS1ppR3lPcnQ0UGJKUXZWTiIsInN1YiI6IjgyNzcwIiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.KzzHXVFZDWWG1y5ZfBOKPrVqnFERhiqRwuq5qAw5Ugw","language":"zh_CN","file":[]},{"type":"bill_to_third","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNDg1NDg1LCJleHAiOjE2ODA1NzE4ODUsIm5iZiI6MTY4MDQ4NTQ4NSwianRpIjoiZUdPcnpHRXNGMmpUVEZUYSIsInN1YiI6IjgxMTk3IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.YBQVL4pJOFh84jnJ_3OncYDSiG6_ER1YhpYn01Zhw3Q","language":"zh_CN","file":[]}]
             */
            $response = $this->signIn($this->user)->json('POST', 'bulk-service/outbound-orders/batch-create', $body);
            $response->assertStatus(422);
        }
    }

    /**
     * @return void
     */
    // public function testSpreadBatchConfirm()
    // {
    //     // 因为业务逻辑变动太大，其他测试已经覆盖到确认接口，这个测试应为是更具 apidoc 自动生成的缺少太多的 mock 数据，已经不可用了。
    //     $bulkOutboundOrderCreate = ['user_id' => 80000];
    //     $getSpecificId = function () {
    //         $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
    //         $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
    //         $bulkOutboundOrder->save();
    //         $delivery = factory(BulkOutboundOrderDelivery::class)->create([
    //             'order_id' => $bulkOutboundOrder->id,
    //         ]);
    //         factory(BulkOutboundOrderDeliveryBox::class)->create([
    //             'delivery_id' => $delivery->id,
    //         ]);

    //         return $bulkOutboundOrder;
    //     };

    //     $callbackFuncs = [
    //         function () {
    //         },
    //     ];
    //     $callbackFuncs[] = function () {
    //         factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'is_mws' => false, 'state' => 'draft']);
    //     };
    //     $callbackFuncs[] = function () {
    //         $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'is_mws' => false, 'state' => 'draft', 'type' => 'customer_label']);
    //         $delivery = factory(BulkOutboundOrderDelivery::class)->create([
    //             'order_id' => $bulkOutboundOrder->id,
    //         ]);
    //         factory(BulkOutboundOrderDeliveryBox::class)->create([
    //             'delivery_id' => $delivery->id,
    //             'label_image_url' => 'label'
    //         ]);
    //     };
    //     $callbackFuncs[] = function () {
    //         $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'is_mws' => false, 'state' => 'draft', 'type' => 'bill_to_third']);
    //         $delivery = factory(BulkOutboundOrderDelivery::class)->create([
    //             'order_id' => $bulkOutboundOrder->id,
    //             'shipping_channel_key' => 'PAC_SS',
    //             'custom_channel' => 1,
    //             'packing_slip_url' => 'abc',

    //         ]);
    //         factory(BulkOutboundOrderDeliveryBox::class)->create([
    //             'delivery_id' => $delivery->id,
    //             'tracking_no' => 'test'
    //         ]);
    //     };

    //     $specificIds = $getSpecificId()->id . ',' . $getSpecificId()->id;
    //     $bodyList = array(
    //         0 =>
    //             array(
    //                 'specificIds' => $specificIds,
    //             ),
    //         1 =>
    //             array(
    //                 'preCheck' => false,
    //                 'search-equals-state' => 'draft',
    //             ),
    //         2 =>
    //             array(
    //                 'preCheck' => false,
    //                 'search-equals-type' => 'customer_label',
    //                 'search-equals-state' => 'draft',
    //             ),
    //         3 =>
    //             array(
    //                 'preCheck' => false,
    //                 'warehouseId' => '1',
    //                 'search-equals-type' => 'bill_to_third',
    //                 'search-equals-state' => 'draft',
    //             ),
    //     );
    //     foreach ($bodyList as $k => $body) {
    //         if (isset($callbackFuncs[$k])) {
    //             $callbackFuncs[$k]();
    //         }
    //         /**
    //          * url = /bulk-service/outbound-orders/spread-batch-confirm
    //          * method = PATCH
    //          * body = [{"specificIds":"482720981262143488,482719727723089920,482719075286519808"},{"preCheck":false,"search-equals-state":"draft"},{"preCheck":false,"search-equals-type":"customer_label","search-equals-state":"draft"},{"preCheck":false,"warehouseId":"2","search-equals-type":"bill_to_third","search-equals-state":"draft"}]
    //          */
    //         $response = $this->signIn($this->user)->json('PATCH', 'bulk-service/outbound-orders/spread-batch-confirm', $body);
    //         $response->assertStatus(200);
    //         // 大宗批量确认任务现在是异步，每次测试后，从数据库中删除，不然会返回422 已有相同类型的任务在处理
    //         \App\BackendTask::query()->where('user_id', '=', 80000)->where('type', '=', 'bulk_outbound_orders_confirm')->delete();
    //     }
    // }

    /**
     * @return void
     */
    public function testSpreadBatchDelete()
    {
        $callbackFuncs = [];
        $callbackFuncs[] = function () {
            factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'is_mws' => false, 'state' => 'draft']);
        };
        $callbackFuncs[] = function () {
            factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'is_mws' => false, 'state' => 'draft', 'type' => 'bill_to_third']);
        };
        $bodyList = array(
            0 =>
                array(
                    'preCheck' => false,
                    'search-equals-state' => 'draft',
                ),
            1 =>
                array(
                    'preCheck' => false,
                    'warehouseId' => '1',
                    'search-equals-type' => 'bill_to_third',
                    'search-equals-state' => 'draft',
                ),
        );
        foreach ($bodyList as $k => $body) {
            if (isset($callbackFuncs[$k])) {
                $callbackFuncs[$k]();
            }
            /**
             * url = /bulk-service/outbound-orders/spread-batch-delete
             * method = DELETE
             * body = [{"preCheck":false,"search-equals-state":"draft"},{"preCheck":false,"warehouseId":"2","search-equals-type":"bill_to_third","search-equals-state":"draft"}]
             */
            $response = $this->signIn($this->user)->json('DELETE', 'bulk-service/outbound-orders/spread-batch-delete', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeState()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
        $bodyList = array(
            0 =>
                array(
                    'event' => 'confirm',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/482714688753373184/change-state
             * method = PATCH
             * body = [{"event":"confirm"}]
             */
            $response = $this->signIn($this->user)->json('PATCH', 'bulk-service/outbound-orders/' . $bulkOutboundOrder->id . '/change-state', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testRemarkSave()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
        $bodyList = array(
            0 =>
                array(
                    'remark' => '1.能用原装箱的麻烦使用原装箱，谢谢',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/483241974288224256/remark-save
             * method = PATCH
             * body = [{"remark":"1.\u80fd\u7528\u539f\u88c5\u7bb1\u7684\u9ebb\u70e6\u4f7f\u7528\u539f\u88c5\u7bb1\uff0c\u8c22\u8c22"}]
             */
            $response = $this->signIn($this->user)->json('PATCH', 'bulk-service/outbound-orders/' . $bulkOutboundOrder->id . '/remark-save', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testLackLabelOrders()
    {
        $bodyList = array(
            0 =>
                array(
                    'onlyCount' => '1',
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/lack-label-orders
             * method = GET
             * body = [{"onlyCount":"1"},{"perPage":"50","page":"1"}]
             */
            $response = $this->signIn($this->user)->json('GET', 'bulk-service/outbound-orders/lack-label-orders', $body);
            $response->assertStatus(200);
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
                    'g' => '1680307481658',
                    'perPage' => '20',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680307481658',
                    'perPage' => '20',
                    'page' => '1',
                    'search-equals-state' => 'waiting_for_ship',
                ),
            2 =>
                array(
                    'g' => '1680314466918',
                    'perPage' => '20',
                    'page' => '1',
                    'queryDateRange' => '2023-03-01 - 2023-04-01',
                    'warehouseId' => '11',
                ),
            3 =>
                array(
                    'g' => '1680314581620',
                    'perPage' => '20',
                    'page' => '1',
                    'queryDateRange' => null,
                    'warehouseId' => '430209440315215872',
                    'search-multiEquals-orderId' => 'B828372303310121',
                ),
            4 =>
                array(
                    'g' => '1680439623708',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483254007972892672',
                    'type' => 'bill_to_third',
                ),
            5 =>
                array(
                    'g' => '1680442621478',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483266584740237312',
                    'type' => 'vc',
                ),
            6 =>
                array(
                    'g' => '1680443469110',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483270094399606784',
                    'type' => 'customer_label',
                ),
            7 =>
                array(
                    'g' => '1680436765373',
                    'perPage' => '20',
                    'page' => '1',
                    'id' => '483241974288224256',
                    'type' => 'transfer',
                ),
            8 =>
                array(
                    'g' => '1680512283238',
                    'perPage' => '20',
                    'page' => '1',
                    'search-equals-type' => 'customer_label',
                    'search-equals-state' => 'draft',
                    'multiSkuOrBarCode' => 'tetfsdfs',
                    'id' => '483558770790764544',
                    'type' => 'customer_label',
                ),
            9 =>
                array(
                    'g' => '1681263796574',
                    'perPage' => '20',
                    'page' => '1',
                    'search-relates-deliveries|reference_1,reference_2' => null,
                    'search-multiEquals-orderId' => null,
                    'queryDateRange' => null,
                    'warehouseId' => '2',
                    'search-relatesMultiEquals-boxes|tracking_no' => '1Z585F520334189599',
                ),
            10 =>
                array(
                    'g' => '1681449013517',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => 'on_shelves',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders
             * method = GET
             * body = [{"g":"1680307481658","perPage":"20","page":"1"},{"g":"1680307481658","perPage":"20","page":"1","search-equals-state":"waiting_for_ship"},{"g":"1680314466918","perPage":"20","page":"1","queryDateRange":"2023-03-01 - 2023-04-01","warehouseId":"11"},{"g":"1680314581620","perPage":"20","page":"1","queryDateRange":null,"warehouseId":"430209440315215872","search-multiEquals-orderId":"B828372303310121"},{"g":"1680439623708","perPage":"20","page":"1","id":"483254007972892672","type":"bill_to_third"},{"g":"1680442621478","perPage":"20","page":"1","id":"483266584740237312","type":"vc"},{"g":"1680443469110","perPage":"20","page":"1","id":"483270094399606784","type":"customer_label"},{"g":"1680436765373","perPage":"20","page":"1","id":"483241974288224256","type":"transfer"},{"g":"1680512283238","perPage":"20","page":"1","search-equals-type":"customer_label","search-equals-state":"draft","id":"483558770790764544","type":"customer_label"},{"g":"1681263796574","perPage":"20","page":"1","search-relates-deliveries|reference_1,reference_2":null,"search-multiEquals-orderId":null,"queryDateRange":null,"warehouseId":"2","search-relatesMultiEquals-boxes|tracking_no":"1Z585F520334189599"},{"g":"1681449013517","perPage":"50","page":"1","state":"on_shelves"}]
             */
            $response = $this->signIn($this->user)->json('GET', 'bulk-service/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @group zpc-test-00001
     */
    public function testStore()
    {
        $bodyList = [];
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'state' => 'enabled',
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'boxes' =>
                array(
                    0 =>
                        array(
                            '_id' => 'VV9WQb',
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'id' => $bulkCommodity->id,
                                            'count' => 1,
                                        ),
                                ),
                            'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/04/8c7d1ef3-f5c3-427e-8eb5-a95b174bd097',
                            'tracking_no' => '396485269264',
                        ),
                ),
            'type' => 'customer_label',
        );
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'state' => 'enabled',
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'deliveries' =>
                array(
                    0 =>
                        array(
                            'boxes' =>
                                array(
                                    0 =>
                                        array(
                                            '_id' => 'H1gm0h',
                                            'items' =>
                                                array(
                                                    0 =>
                                                        array(
                                                            'id' => $bulkCommodity->id,
                                                            'count' => 1,
                                                        ),
                                                ),
                                            'label_image_url' => null,
                                            'tracking_no' => null,
                                        ),
                                ),
                            'formData' =>
                                array(
                                    'ship_from' => null,
                                    'reference_1' => null,
                                    'reference_2' => null,
                                    'shipping_channel_key' => 'UPS_GRD',
                                    'billThirdParty' =>
                                        array(
                                            'bill_third_party_account' => '23A79F',
                                            'bill_third_party_postal_code' => '30339',
                                        ),
                                    'ship_to' =>
                                        array(
                                            'contact_name' => 'Roberta Jacksonaskew',
                                            'street1' => '10339 S.union',
                                            'city' => 'CHICAGO',
                                            'state' => 'IL',
                                            'postal_code' => '60628',
                                            'country' => 'US',
                                        ),
                                ),
                        ),
                ),
            'billThirdParty' =>
                array(
                    'bill_third_party_account' => '23A79F',
                    'bill_third_party_postal_code' => '30339',
                ),
            'type' => 'bill_to_third',
        );
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'type' => 'vc',
            'isTransport' => false,
            'deliveries' =>
                array(
                    0 =>
                        array(
                            '_id' => '6ZNhlG',
                            'commodities' =>
                                array(
                                    0 =>
                                        array(
                                            'count' => 1,
                                            'id' => $bulkCommodity->id,
                                        ),
                                ),
                            'boxes' =>
                                array(),
                            'formData' =>
                                array(
                                    'consigneeAddress' =>
                                        array(
                                            'company_name' => 'Amazon',
                                            'street1' => '500 S 48th Street',
                                            'street2' => null,
                                            'country' => 'US',
                                            'state' => 'AZ',
                                            'postal_code' => '85034',
                                            'city' => 'Phoenix',
                                        ),
                                    'sub_box_type' => false,
                                    'warehouse_code' => 'DPX1',
                                ),
                        ),
                ),
        );
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'type' => 'transfer',
            'isTransport' => false,
            'deliveries' =>
                array(
                    0 =>
                        array(
                            '_id' => 'LHRyrh',
                            'commodities' =>
                                array(
                                    0 =>
                                        array(
                                            'count' => 1,
                                            'id' => $bulkCommodity->id,
                                            'newBarcode' => $bulkCommodity->barCode,
                                        ),
                                ),
                            'boxes' =>
                                array(),
                            'formData' =>
                                array(
                                    'consigneeAddress' =>
                                        array(
                                            'country' => 'US',
                                        ),
                                    'sub_box_type' => false,
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders
             * method = POST
             * body = [{"boxes":[{"_id":"VV9WQb","items":[{"id":"388628328254410752","count":1}],"label_image_url":"https:\/\/cdn-assets.iannil.net\/label-of-pdfs\/2023\/04\/8c7d1ef3-f5c3-427e-8eb5-a95b174bd097","tracking_no":"3964 8526 9264"}],"type":"customer_label"},{"deliveries":[{"boxes":[{"_id":"H1gm0h","items":[{"id":"390078240930271232","count":1}],"label_image_url":null,"tracking_no":null}],"formData":{"ship_from":null,"reference_1":null,"reference_2":null,"shipping_channel_key":"UPS_GRD","billThirdParty":{"bill_third_party_account":"23A79F","bill_third_party_postal_code":"30339"},"ship_to":{"contact_name":"Roberta Jacksonaskew","street1":"10339 S.union","city":"CHICAGO","state":"IL","postal_code":"60628","country":"US"}}}],"billThirdParty":{"bill_third_party_account":"23A79F","bill_third_party_postal_code":"30339"},"type":"bill_to_third"},{"type":"vc","isTransport":false,"deliveries":[{"_id":"6ZNhlG","commodities":[{"count":1,"id":4563}],"boxes":[],"formData":{"consigneeAddress":{"company_name":"Amazon","street1":"500 S 48th Street","street2":null,"country":"US","state":"AZ","postal_code":"85034","city":"Phoenix"},"sub_box_type":false,"warehouse_code":"DPX1"}}]},{"type":"transfer","isTransport":false,"deliveries":[{"_id":"LHRyrh","commodities":[{"count":27,"id":"453924179520131072","newBarcode":"B0BVKJTFK9"}],"boxes":[],"formData":{"consigneeAddress":{"country":"US"},"sub_box_type":false}}]}]
             */
            $response = $this->signIn($this->user)->json('POST', 'bulk-service/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->mockUserPanel([
            'user_id' => 80000,
            'balance' => 0,
            'credit' => 0,
        ]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::SOURCE_VC,
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'mergeMeta' => 'true',
                ),
            1 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/482469986204520448
             * method = GET
             * body = [{"mergeMeta":"true"},[]]
             */
            $response = $this->signIn($this->user)->json('GET', 'bulk-service/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'state' => 'enabled',
            'user_id' => 80000,
        ]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $requestIds[] = $bulkOutboundOrder->id;

        $bodyList[] = array(
            'boxes' =>
                array(
                    0 =>
                        array(
                            '_id' => '483440881521790976',
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'id' => $bulkCommodity->id,
                                            'count' => 1,
                                        ),
                                ),
                            'label_image_url' => 'https://cdn-assets.iannil.net/label-of-pdfs/2023/04/6cb04e9d-f5ab-438a-8ae8-a0f286adc4c6',
                            'tracking_no' => '1ZB3F6230306884946',
                        ),
                ),
            'type' => 'customer_label',
        );
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'type' => BulkOutboundOrder::TYPE_TRANSFER]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $requestIds[] = $bulkOutboundOrder->id;
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'type' => 'transfer',
            'isTransport' => false,
            'deliveries' =>
                array(
                    0 =>
                        array(
                            '_id' => '483893794547306496',
                            'commodities' =>
                                array(
                                    0 =>
                                        array(
                                            'count' => 37,
                                            'id' => $bulkCommodity->id,
                                            'newBarcode' => $bulkCommodity->barCode,
                                        ),
                                ),
                            'boxes' =>
                                array(),
                            'formData' =>
                                array(
                                    'consigneeAddress' =>
                                        array(
                                            'company_name' => '沃尔玛仓库-KY1',
                                            'street1' => '120 Velocity Way.',
                                            'street2' => null,
                                            'country' => 'US',
                                            'state' => 'KY',
                                            'city' => 'Shepherdsville',
                                            'postal_code' => '40165',
                                        ),
                                    'warehouse_code' => 'KY1',
                                    'third_part_order_id' => '1733705GDM',
                                    'sub_box_type' => 1,
                                ),
                        ),
                ),
        );

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1, 'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $requestIds[] = $bulkOutboundOrder->id;
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList[] = array(
            'deliveries' =>
                array(
                    0 =>
                        array(
                            'boxes' =>
                                array(
                                    0 =>
                                        array(
                                            '_id' => '484911874228490240',
                                            'items' =>
                                                array(
                                                    0 =>
                                                        array(
                                                            'id' => $bulkCommodity->id,
                                                            'count' => 1,
                                                        ),
                                                ),
                                            'label_image_url' => null,
                                            'tracking_no' => null,
                                        ),
                                ),
                            'formData' =>
                                array(
                                    'ship_from' =>
                                        array(
                                            'phone' => null,
                                            'contact_name' => null,
                                        ),
                                    'reference_1' => '1843373',
                                    'reference_2' => '20230407_82793_BILL_TO_THIRD_7',
                                    'shipping_channel_key' => 'UPS_GRD',
                                    'billThirdParty' =>
                                        array(
                                            'bill_third_party_account' => 'R863V3',
                                            'bill_third_party_postal_code' => '29180',
                                        ),
                                    'ship_to' =>
                                        array(
                                            'contact_name' => 'Verol Simon',
                                            'phone' => '(214) 668-8076',
                                            'email' => null,
                                            'street1' => '3128 Crest Ridge Dr',
                                            'street2' => null,
                                            'country' => 'US',
                                            'state' => 'TX',
                                            'city' => 'Dallas',
                                            'postal_code' => '75228',
                                        ),
                                ),
                        ),
                ),
            'billThirdParty' =>
                array(
                    'bill_third_party_account' => 'R863V3',
                    'bill_third_party_postal_code' => '29180',
                ),
            'type' => 'bill_to_third',
        );

        foreach ($bodyList as $k => $body) {
            /**
             * url = /bulk-service/outbound-orders/483440881253355520
             * method = PATCH
             * body = [{"boxes":[{"_id":"483440881521790976","items":[{"id":"442256538619482112","count":1}],"label_image_url":"https:\/\/cdn-assets.iannil.net\/label-of-pdfs\/2023\/04\/6cb04e9d-f5ab-438a-8ae8-a0f286adc4c6","tracking_no":"1ZB3F6230306884946"}],"type":"customer_label"},{"type":"transfer","isTransport":false,"deliveries":[{"_id":"483893794547306496","commodities":[{"count":37,"id":"483890226226401280","newBarcode":"00658738998115"},{"count":40,"id":"483890753790152704","newBarcode":"00658738998139"},{"count":29,"id":"483890396817133568","newBarcode":"00658738998122"},{"count":19,"id":"483890929082699776","newBarcode":"00658738998146"}],"boxes":[],"formData":{"consigneeAddress":{"company_name":"\u6c83\u5c14\u739b\u4ed3\u5e93-KY1","street1":"120 Velocity Way.","street2":null,"country":"US","state":"KY","city":"Shepherdsville","postal_code":"40165"},"warehouse_code":"KY1","third_part_order_id":"1733705GDM","sub_box_type":1}}]},{"deliveries":[{"boxes":[{"_id":"484911874228490240","items":[{"id":"413145250064896000","count":1}],"label_image_url":null,"tracking_no":null}],"formData":{"ship_from":{"phone":null,"contact_name":null},"reference_1":"1843373","reference_2":"20230407_82793_BILL_TO_THIRD_7","shipping_channel_key":"UPS_GRD","billThirdParty":{"bill_third_party_account":"R863V3","bill_third_party_postal_code":"29180"},"ship_to":{"contact_name":"Verol Simon","phone":"(214) 668-8076","email":null,"street1":"3128 Crest Ridge Dr","street2":null,"country":"US","state":"TX","city":"Dallas","postal_code":"75228"}}}],"billThirdParty":{"bill_third_party_account":"R863V3","bill_third_party_postal_code":"29180"},"type":"bill_to_third"}]
             */
            $outboundOrderId = 0;
            if (isset($requestIds[$k])) {
                $outboundOrderId = $requestIds[$k];
            }
            $response = $this->signIn($this->user)->json('PATCH', 'bulk-service/outbound-orders/' . $outboundOrderId, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/483254007972892672
             * method = DELETE
             * body = [[]]
             */
            $response = $this->signIn($this->user)->json('DELETE', 'bulk-service/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @group testExportSubBoxes
     */
    public function testExportSubBoxes()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);
        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
        $bulkOutboundOrder->save();
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-orders/483836312877666304/export-sub-boxes
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNTc1NTc5LCJleHAiOjE2ODA2NjE5NzksIm5iZiI6MTY4MDU3NTU3OSwianRpIjoiamo3WDA4R3M1eTNSemE0SCIsInN1YiI6IjgyMTI0IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.O8f2wTMV2r9xn2IR8vFGMN4MIJ1pv8OqehD2-VwdeUU","language":"zh_CN"}]
             */
            $response = $this->signIn($this->user)->json('POST', 'bulk-service/outbound-orders/' . $bulkOutboundOrder->id . '/export-sub-boxes', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);
        }
    }

    /**
     * 测试确认分箱，库存不足失败
     * @return void
     */
    public function testChangeStateConfirmSubBoxFail()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create(['user_id' => 80000, 'warehouse_id' => 1]);

        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->signIn($this->user)->json('PATCH', 'bulk-service/outbound-orders/' . $bulkOutboundOrder->id . '/change-state', [
            'event' => 'confirm-sub-box'
        ]);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '库存不足，订单锁定库存失败',
            'code' => 400,
            'data' => [],
            'meta' => []
        ]);
    }
}

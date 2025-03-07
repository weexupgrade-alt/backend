<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\PackingMaterial;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkOutboundOrdersController.php
 */
class BulkOutboundOrdersControllerTest extends FeatureTestCase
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
    public function testGetLabel()
    {
        Queue::fake();
        $bodyList = array(
            0 =>
                array(),
        );
        putenv("KAFKA_ENABLE=true");
        $address = factory(OrderAddress::class)->make();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->shipTo()->save($address);
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
            'meta' => ['ups_label' => true]
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483841504696209408/get-label
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-label', $body);
            //服务不可用，请联系物流渠道
            $response->assertStatus(422);
        }
    }

    public function testSubBox()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockMessageServer();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        factory(PackingMaterial::class, 3)->create();

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $item = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $commodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $bulkOutboundOrder->confirm();

        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483523607931260928/sub-box
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/sub-box', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeState()
    {
        DB::enableQueryLog();// 开启日志支持
        $this->mockMessageServer();
        $bulkOutboundOrders = [];

        for ($a = 0; $a <= 1; $a++) {
            $commodity = factory(Commodity::class)->create();
            $container = factory(WarehouseStorage::class)->create([
                'warehouse_id' => 1,
                'type' => WarehouseStorage::TYPE_BOX,
                'user_id' => 80000,
                'storage_area' => Warehouse::AREA_RACK,
                'commodity_id' => $commodity->id,
                'maxcount' => 1000,
                'is_transport' => false,
            ]);
            factory(WarehouseStorageHistory::class)->create([
                'container_id' => $container->id,
                'released_at' => null,
                'user_id' => 80000
            ]);
            $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
            ]);
            $batch = factory(WarehouseStorageBoxCommodity::class)->create([
                'commodity_id' => $commodity->id,
                'box_id' => $bulkStorageBox->id,
                'mounted_count' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'warehouse_id' => 1,
            ]);
            $container->take_batch_id = $batch->id;
            $container->take_batch_time = $batch->put_on_at;
            $container->save();

            $this->commodityWarehouseCreateOrUpdate([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ]);

            $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
                'type' => BulkOutboundOrder::TYPE_TRANSFER,
                'order_type' => BulkOutboundOrder::TYPE_TRANSFER,
                'warehouse_id' => 1,
                'user_id' => 80000
            ]);

            $bulkOutboundOrder->shipTo()->create();

            $bulkOutboundOrder->items()->create([
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);

            // 先要锁定库存，生成下架方案，才能正常出库
            $bulkOutboundOrder->runEvent('to_lock_and_sort');
            $bulkOutboundOrder->runEvent('accounting_inventory');

            $box = factory(OutboundOrderDeliveryBox::class)->create([
                'order_id' => $bulkOutboundOrder->id,
                'base_shipping_charge' =>  1,
            ]);
            $boxItem = factory(OutboundOrderDeliveryBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);
            $bulkOutboundOrder->state = BulkOutboundOrder::STATE_DRAFT;
            $bulkOutboundOrder->save();
            $bulkOutboundOrder->confirm();

            $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
            $bulkOutboundOrder->save();
            $bulkOutboundOrders[] = $bulkOutboundOrder->id;
        }


        $bulkOutboundOrder->price_table = [
            'items' => [
                [
                    'name' => '处理费',
                    'base' => 100,
                    'operation' => [
                        'discount' => [
                            'value' => null,
                            'operator' => '*'
                        ]
                    ],
                    'addtion' => [],
                    'logMeta' => [],
                    'price' => 100.0
                ]
            ],
            'sum' => 100.0
        ];
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrders[0] . '/change-state', [
            'event' => 'confirm-ship',
        ]);
        $response->assertStatus(200);

//        $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-outbound-orders/' . $bulkOutboundOrders[1] . '/change-state', [
//            'event' => 'confirm-ship',
//        ]);
//        $response->assertStatus(200);
    }

    public function testGetLabels()
    {
        Queue::fake();
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        putenv("KAFKA_ENABLE=true");
        $this->mockUserPanel([]);

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
            'meta' => ['ups_label' => true]
        ]);

        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/489035255022489600/get-labels
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgxOTExNDQ5LCJleHAiOjE2ODE5OTc4NDksIm5iZiI6MTY4MTkxMTQ0OSwianRpIjoiY09BOUZPNDZPcjZIZVhkZCIsInN1YiI6IjciLCJwcnYiOiJkNDVmNGRiNjg4Y2I3ZWNlOTcyNjVmYWRhMGNjYWJhOWE1YzFiN2RmIn0.24OIeReQ3GmyyWOYT0M3K3PlNx6mlj8e2H3SBtZySzo","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-labels', $body);
            $response->assertStatus(200);
        }
    }

    public function testPrintPickList()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL
        ]);
        $bulkOutboundOrder->state = $bulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483623629008015360/print-pick-list
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNDk5OTU0LCJleHAiOjE2ODA1ODYzNTQsIm5iZiI6MTY4MDQ5OTk1NCwianRpIjoiZTNXWmNLYmRBVWx5Q2VWSiIsInN1YiI6IjM1MDM1MTQwNzgzMDAxNjAwMCIsInBydiI6ImQ0NWY0ZGI2ODhjYjdlY2U5NzI2NWZhZGEwY2NhYmE5YTVjMWI3ZGYifQ._TeZSsXmyU12wwLwf6bmGGWIEdhfU1j7dQReQXqAJXc","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/print-pick-list', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testPrintSubBoxList()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        $this->mockUserPanel([]);
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_TRANSFER // 批量中转才有箱子
        ]);
        $bulkOutboundOrder->state = $bulkOutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483563243667853312/print-subbox-list
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNDk5OTU0LCJleHAiOjE2ODA1ODYzNTQsIm5iZiI6MTY4MDQ5OTk1NCwianRpIjoiZTNXWmNLYmRBVWx5Q2VWSiIsInN1YiI6IjM1MDM1MTQwNzgzMDAxNjAwMCIsInBydiI6ImQ0NWY0ZGI2ODhjYjdlY2U5NzI2NWZhZGEwY2NhYmE5YTVjMWI3ZGYifQ._TeZSsXmyU12wwLwf6bmGGWIEdhfU1j7dQReQXqAJXc","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/print-subbox-list', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStoreAddtionPrice()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'price' => 76.8,
                    'name' => '附加换标费',
                    'remark' => '附加换标费',
                    'charge_name' => '处理费',
                ),
            1 =>
                array(
                    'name' => '包材',
                    'price' => 3,
                    'charge_name' => '处理费',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483893319324274688/store-addtion-price
             * method = PATCH
             * body = [{"price":76.8,"name":"\u9644\u52a0\u6362\u6807\u8d39","remark":"\u9644\u52a0\u6362\u6807\u8d39","charge_name":"\u5904\u7406\u8d39"},{"name":"\u5305\u6750","price":3,"charge_name":"\u5904\u7406\u8d39"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/store-addtion-price', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroyAddtionPrice()
    {
        $priceTable = [
            "处理费" => [
                [
                    "name" => "附加换标费",
                    "base" => 76.8,
                    "remark" => "附加换标费",
                    "operation" => [],
                    "price" => 76.8,
                ],
                [
                    "name" => "包材",
                    "base" => 3,
                    "remark" => null,
                    "operation" => [],
                    "price" => 3,
                ],
            ]
        ];
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'addtion_price_table' => $priceTable,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'charge_name' => '处理费',
                    'name' => '包材',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/477411850514993152/destroy-addtion-price
             * method = PATCH
             * body = [{"charge_name":"\u5904\u7406\u8d39","name":"\u81ea\u63d0"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/destroy-addtion-price', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCheckInventories()
    {
        $commodity = factory(Commodity::class)->create();
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ids' => $bulkOutboundOrder->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/check-inventories
             * method = GET
             * body = [{"ids":"482720981262143488,482719727723089920,482719075286519808"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/check-inventories', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @deprecated
     */
//    public function testPrintLabels()
//    {
//        Queue::fake();
//        putenv("KAFKA_ENABLE=true");
//        $this->mockUserPanel([]);
//        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
//            'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
//            'label_image_url' => 'http://baidu.com/label-of-pdfs',
//            'meta' => ['ups_label' => true]
//        ]);
//
//        $bodyList = array(
//            0 =>
//                array(
//                    'ids' => $bulkOutboundOrder->id,
//                    'language' => 'zh_CN',
//                ),
//        );
//        foreach ($bodyList as $body) {
//            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/print-labels', $body);
//            $response->assertStatus(200);
//        }
//    }

    /**
     * @return void
     */
    public function testGetLastPrintedAt()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ids' => $bulkOutboundOrder->id,
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/last-printed-at
             * method = GET
             * body = [{"ids":"482719075286519808,482719727723089920,482720981262143488","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNDU5OTU5LCJleHAiOjE2ODA1NDYzNTksIm5iZiI6MTY4MDQ1OTk1OSwianRpIjoiZjBCczZhTmh0dXJhaGFiUCIsInN1YiI6IjM1IiwicHJ2IjoiZDQ1ZjRkYjY4OGNiN2VjZTk3MjY1ZmFkYTBjY2FiYTlhNWMxYjdkZiJ9.TdGHmc5VzwHC1aJs7iaHaySTaeu-Qphy7oJlEW4Xamc","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/last-printed-at', $body);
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
                    'g' => '1680305131746',
                    'perPage' => '20',
                    'page' => '1',
                    'search-multiEquals-orderId' => null,
                    'search-equals-user_id' => '82294',
                ),
            1 =>
                array(
                    'g' => '1680309601534',
                    'perPage' => '20',
                    'page' => '1',
                ),
            2 =>
                array(
                    'g' => '1680309601534',
                    'perPage' => '20',
                    'page' => '1',
                    'warehouseId' => '2',
                    'search-equals-user_id' => '82229',
                    'search-equals-state' => 'waiting_for_ship',
                ),
            3 =>
                array(
                    'g' => '1680310734970',
                    'perPage' => '20',
                    'page' => '1',
                    'search-equals-user_id' => '81924',
                ),
            4 =>
                array(
                    'g' => '1680295479022',
                    'perPage' => '200',
                    'page' => '1',
                    'search-equals-user_id' => '82837',
                    'search-equals-type' => 'customer_label',
                    'search-equals-state' => 'waiting_for_ship',
                    'is_printed' => 'false',
                ),
            5 =>
                array(
                    'g' => '1680295479022',
                    'perPage' => '200',
                    'page' => '1',
                    'search-equals-user_id' => '82837',
                    'search-equals-type' => null,
                    'search-equals-state' => 'waiting_for_ship',
                    'is_printed' => 'true',
                    'queryDateRange' => '2023-03-31 - 2023-04-01',
                ),
            6 =>
                array(
                    'g' => '1680312446958',
                    'perPage' => '20',
                    'page' => '1',
                    'search-multiEquals-orderId' => null,
                    'warehouseId' => '2',
                    'search-relatesMultiEquals-boxes|tracking_no' => null,
                ),
            7 =>
                array(
                    'g' => '1680295479022',
                    'perPage' => '200',
                    'page' => '1',
                    'search-equals-user_id' => null,
                    'search-equals-type' => null,
                    'search-equals-state' => null,
                    'is_printed' => null,
                    'queryDateRange' => null,
                    'search-multiEquals-orderId' => null,
                    'search-relatesMultiEquals-boxes|tracking_no' => '1ZAX64710393701757,1ZAX64710392356785,1ZAX64710394626828,1ZAX64710391477003,1ZAX64710391821194,1ZAX64710391080217,1ZAX64710391967779,1ZAX64710393645738,1ZAX64710393093147,1ZAX64710391578163,1ZAX64710391551959,1ZAX64710391293729,1ZAX64710393161117,1ZAX64710391650093,1ZAX64710392811907,1ZAX64710394319688,1ZAX64710393104670,1ZAX64710390756856,1ZAX64710394878637,1ZAX64710391329066,1ZAX64710392992043,1ZB3F6230306884946',
                ),
            8 =>
                array(
                    'perPage' => '200',
                    'page' => '1',
                    'search-equals-user_id' => '82362',
                    'search-equals-type' => 'customer_label',
                    'search-equals-state' => 'waiting_for_ship',
                    'is_printed' => 'false',
                    'queryDateRange' => null,
                    'search-multiEquals-orderId' => null,
                    'search-relatesMultiEquals-boxes|tracking_no' => null,
                ),
            9 =>
                array(
                    'multiOrderIdOrTrackingNo' => 'B800002305050019,B800002305100004',
                    'multiSkuOrBarCode' => 'sku1,sku2'
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders
             * method = GET
             * body = [{"g":"1680305131746","perPage":"20","page":"1","search-multiEquals-orderId":null,"search-equals-user_id":"82294"},{"g":"1680309601534","perPage":"20","page":"1"},{"g":"1680309601534","perPage":"20","page":"1","warehouseId":"2","search-equals-user_id":"82229","search-equals-state":"waiting_for_ship"},{"g":"1680310734970","perPage":"20","page":"1","search-equals-user_id":"81924"},{"g":"1680295479022","perPage":"200","page":"1","search-equals-user_id":"82837","search-equals-type":"customer_label","search-equals-state":"waiting_for_ship","is_printed":"false","SKU":null},{"g":"1680295479022","perPage":"200","page":"1","search-equals-user_id":"82837","search-equals-type":null,"search-equals-state":"waiting_for_ship","is_printed":"true","SKU":null,"queryDateRange":"2023-03-31 - 2023-04-01"},{"g":"1680312446958","perPage":"20","page":"1","search-multiEquals-orderId":null,"warehouseId":"2","search-relatesMultiEquals-boxes|tracking_no":null,"SKU":"774144574184"},{"g":"1680295479022","perPage":"200","page":"1","search-equals-user_id":null,"search-equals-type":null,"search-equals-state":null,"is_printed":null,"SKU":null,"queryDateRange":null,"search-multiEquals-orderId":null,"search-relatesMultiEquals-boxes|tracking_no":"1ZAX64710393701757,1ZAX64710392356785,1ZAX64710394626828,1ZAX64710391477003,1ZAX64710391821194,1ZAX64710391080217,1ZAX64710391967779,1ZAX64710393645738,1ZAX64710393093147,1ZAX64710391578163,1ZAX64710391551959,1ZAX64710391293729,1ZAX64710393161117,1ZAX64710391650093,1ZAX64710392811907,1ZAX64710394319688,1ZAX64710393104670,1ZAX64710390756856,1ZAX64710394878637,1ZAX64710391329066,1ZAX64710392992043,1ZB3F6230306884946"},{"perPage":"200","page":"1","search-equals-user_id":"82362","search-equals-type":"customer_label","search-equals-state":"waiting_for_ship","is_printed":"false","SKU":"502Q-CREAM","queryDateRange":null,"search-multiEquals-orderId":null,"search-relatesMultiEquals-boxes|tracking_no":null},[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        $commodity = factory(Commodity::class)->create();

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container,
        ]);

        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $storageBox->id,
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => $bulkStorageBoxItem->box->container->warehouse_id,
        ]);
        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $bodyList = array(
            0 =>
                array(
                    'mergeMeta' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/482161507837284352
             * method = GET
             * body = [{"mergeMeta":"true"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
            $response->assertSee($bulkStorageBoxItem->box->container->join_container_id);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tray_count' => 0,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/482421623274737664
             * method = PATCH
             * body = [{"tray_count":0}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // $bulkOutboundOrder->state = BulkOutboundOrder::STATE_FINISHED;
        $bulkOutboundOrder->save();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/482469986204520448
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/outbound-orders/' . $bulkOutboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 分箱、库存不足失败
     */
    public function testSubBoxLackStockFail()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockMessageServer();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id
        ]);

        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-orders/483523607931260928/sub-box
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/sub-box', $body);
            $response->assertStatus(422);
            $response->assertExactJson([
                'message' => '库存不足，订单锁定库存失败',
                'code' => 0
            ]);
        }
    }

    /**
     * 分箱、非大宗订单失败
     */
    public function testSubBoxNotBulkOtderFail()
    {
        $this->mockMessageServer();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'outbound_order',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/sub-box');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单类型：' . $bulkOutboundOrder->order_type . ' 不支持分箱',
            'code' => 0
        ]);
    }

    /**
     * getLabel、非大宗订单失败
     */
    public function testGetLabelNotBulkOtderFail()
    {
        $this->mockMessageServer();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'outbound_order',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('POST', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-label');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单类型：' . $bulkOutboundOrder->order_type . ' 不支持该操作',
            'code' => 0
        ]);
    }

    /**
     * getLabels、非大宗订单失败
     */
    public function testGetLabelsNotBulkOtderFail()
    {
        $this->mockMessageServer();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'outbound_order',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $bulkOutboundOrder->id . '/get-labels');
        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '订单类型：' . $bulkOutboundOrder->order_type . ' 不支持该操作',
            'code' => 0
        ]);
    }
}

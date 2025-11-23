<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
use App\OrderItem;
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
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/OutboundOrdersController.php
 */
// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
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

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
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

        $bulkOutboundOrder->runEvent('confirming');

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
    public function testGetLabel()
    {
        Queue::fake();
        $bodyList = array(
            0 =>
                array(),
        );
        putenv("KAFKA_ENABLE=true");
        $address = factory(OrderAddress::class)->make();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->shipTo()->save($address);
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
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

    /**
     * @return void
     */
    public function testSearch()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $this->user->default_warehouse
        ]);
        $outboundOrder->state = OutboundOrder::STATE_SORTED;
        $outboundOrder->save();
        $bodyList = array(
            0 =>
                array(
                    'query1' => $outboundOrder->orderId,
                    'query2' => $outboundOrder->orderId,
                    'query3' => $outboundOrder->orderId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/search
             * method = GET
             * body = [{"query1":"9632080400654902070400396443702880","query2":"396443702880"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeShippingChannel()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'commit' => 'commit',
                    'orderId' => $outboundOrder->orderId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/change-shipping-channel
             * method = GET
             * body = [{"commit":"commit","orderId":"9374810912401901906747"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', $body);
            $response->assertStatus(200);
        }

        // 断言大宗订单不支持变更渠道
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('该类型的订单不支持变更渠道：bill_to_third', $response->json('message'));

        // 订单所属仓库与登录用户仓库不一致
        $outboundOrder->warehouse_id = $outboundOrder->warehouse_id + 1;
        $outboundOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);

        $response->assertStatus(422)
            ->assertExactJson([
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);

        // 语言切换成英文
        app()->setLocale('en_US');
        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/change-shipping-channel', [
            'commit' => 'commit',
            'orderId' => $outboundOrder->orderId,
        ]);

        // dd($response->json());
        $response->assertStatus(422)
            ->assertExactJson([
                'message' => 'Order warehouse does not match current admin warehouse, operation prohibited.',
                'code' => 422,
            ]);
    }

    /**
     * @return void
     */
    public function testChangeOrderShippingChannel()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'newChannelKey' => 'DHL_EC_EXP',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/483115014249648128/change-shipping-channel
             * method = PATCH
             * body = [{"newChannelKey":"DHL_EC_EXP"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $outboundOrder->id . '/change-shipping-channel', $body);
            $response->assertStatus(200);
        }

        // 断言大宗订单不支持变更渠道
        $outboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-orders/' . $outboundOrder->id . '/change-shipping-channel', [
            'newChannelKey' => 'DHL_EC_EXP',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('该类型的订单不支持变更渠道bill_to_third', $response->json('message'));
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $order = \factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $order->delete();

        $bodyList = array(
            0 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => '1Z585F520320821475',
                ),
            2 =>
                array(
                    'g' => '1680310939554',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => '1Z585F520320821475',
                    'warehouseId' => '2',
                ),
            3 =>
                array(
                    'g' => '1680484768921',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '81672',
                    'warehouseId' => null,
                    'queryState' => 'sorted',
                ),
            4 =>
                array(
                    'g' => '1680485236176',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => null,
                    'warehouseId' => '2',
                    'queryUserId' => '81595',
                    'queryState' => 'sorted',
                ),
            5 =>
                array(
                    'g' => '1680573104255',
                    'perPage' => '50',
                    'page' => '1',
                    'queryMultiOrderId' => null,
                    'warehouseId' => null,
                    'queryDateRange' => '2023-02-23 - 2023-04-04',
                    'queryUserId' => '82294',
                    'queryState' => 'finished',
                ),
            6 =>
                array(
                    'g' => '1681700389635',
                    'perPage' => '20',
                    'page' => '1',
                    'queryMultiOrderId' => 'O818522304130008',
                    'warehouseId' => '11',
                    'SKU' => '51510C-C-1',
                    'queryState' => 'sorted',
                    'search-multiEquals-orderId' => null,
                    'search-equals-type' => null,
                ),
            7 =>
                array(
                    'queryState' => 'deleted',
                    'exportExcel' => 1,
                    'queryUserId' => 80000,
                    'warehouseId' => 1,
                    'orderType' => $order->orderType,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders
             * method = GET
             * body = [{"g":"1680310939554","perPage":"50","page":"1"},{"g":"1680310939554","perPage":"50","page":"1","queryMultiOrderId":"1Z585F520320821475"},{"g":"1680310939554","perPage":"50","page":"1","queryMultiOrderId":"1Z585F520320821475","warehouseId":"2"},{"g":"1680484768921","perPage":"50","page":"1","queryUserId":"81672","warehouseId":null,"queryState":"sorted"},{"g":"1680485236176","perPage":"50","page":"1","queryMultiOrderId":null,"warehouseId":"2","queryUserId":"81595","queryState":"sorted"},{"g":"1680573104255","perPage":"50","page":"1","queryMultiOrderId":null,"warehouseId":null,"queryDateRange":"2023-02-23 - 2023-04-04","queryUserId":"82294","queryState":"finished"},{"g":"1681700389635","perPage":"20","page":"1","queryMultiOrderId":"O818522304130008","warehouseId":"11","SKU":"51510C-C-1","queryState":"sorted","search-multiEquals-orderId":null,"search-equals-type":null}]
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
        $address = factory(OrderAddress::class)->make();
        $outboundOrder = factory(OutboundOrder::class)->create();
        $outboundOrder->shipTo()->save($address);
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'json' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/478436040080756736
             * method = GET
             * body = [[],{"json":"true"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testDestroy()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/478750619302236160
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/outbound-orders/' . $outboundOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试是否多单筛选
     */
    public function testMultiOrder()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // whj-notice: 正常更新了 item_count 后再打开
        //        $this->adminSignIn()->json('GET', '/admin/outbound-orders', [
        //            'queryIsMultiOrder' => 'true'
        //        ])->assertOk()->assertSee($order->id);
        //        $this->adminSignIn()->json('GET', '/admin/outbound-orders', [
        //            'queryIsMultiOrder' => 'false'
        //        ])->assertOk()->assertDontSee($order->id);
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

            $bulkOutboundOrder = factory(OutboundOrder::class)->create([
                'order_type' => OutboundOrder::TYPE_TRANSFER,
                'warehouse_id' => 1,
                'user_id' => 80000,
                'shipping_channel_key' => null,
            ]);

            $bulkOutboundOrder->shipTo()->create();

            $bulkOutboundOrder->items()->create([
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);

            // 先要锁定库存，生成下架方案，才能正常出库
            $bulkOutboundOrder->runEvent('confirming');
            $box = factory(OutboundOrderDeliveryBox::class)->create([
                'order_id' => $bulkOutboundOrder->id,
                'base_shipping_charge' =>  1,
            ]);
            $boxItem = factory(OutboundOrderDeliveryBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $commodity->id,
                'count' => 1,
            ]);
            $bulkOutboundOrder->state = OutboundOrder::STATE_DRAFT;
            $bulkOutboundOrder->save();
            $bulkOutboundOrder->runEvent('confirming');

            $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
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

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'label_image_url' => 'http://baidu.com/label-of-pdfs',
        ]);

        foreach ($bodyList as $body) {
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER // 批量中转才有箱子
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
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
     */
    public function testUpdate()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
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

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
            'is_transport' => false,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $bulkOutboundOrder->save();

        $bulkOutboundOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]);
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        // 模拟几个业务类型的下架方案
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
            'source_id' => 123456789012345,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
        ]);

        factory(WarehouseStorageCommodityBacklog::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'source_id' => 543210987654321,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'warehouses_storages_id' => factory(WarehouseStorage::class)->create(),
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
                'message' => '订单 item BarCode ： ' . $commodity->barcode . ' 锁定库存失败，需要数量 1 ， 锁定状态 无货 ， 库存详情：总库存 0 ， 可用库存 0 ， 锁定数量 0 ， 其他业务锁定情况：commodity_discard: 123456789012345，锁定数量：1;outbound: 543210987654321，锁定数量：1;',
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
// @codingStandardsIgnoreEnd

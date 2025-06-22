<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/ReturnOrdersController.php
 */
class ReturnOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testConfirm()
    {
        $userId = 80000;
        $warehouseId = User::query()
            ->where('id', $userId)
            ->value('default_warehouse');

        $address = factory(OrderAddress::class)->make();
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => $userId,
            'price_table' => ['sum' => 1, 'items' => []],
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => $warehouseId,
        ]);
        $returnOrder->shipFrom()->save($address);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $returnOrder->user_id,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => 'App\ReturnOrder',
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $response = $this->json('PATCH', 'home/return-orders/' . $returnOrder->id . '/confirm');
        $response->assertStatus(200);

        $this->assertEquals(ReturnOrder::STATE_CONFIRMED, $returnOrder->refresh()->state);

        // 仓库-产品关系，仓库客户关系是否建立
        $this->assertTrue(
            WarehouseCommodity::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $commodity->id,
                ])
                ->exists()
        );

        $this->assertTrue(
            WarehouseUser::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'user_id' => $userId,
                ])
                ->exists()
        );
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'currentState' => 'draft',
                    'g' => '1680317284033',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'currentState' => 'draft',
                    'g' => '1680317284033',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => 'confirmed',
                ),
            2 =>
                array(
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
            3 =>
                array(
                    'currentState' => 'draft',
                    'g' => '1680438642208',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => 'finished',
                ),
            4 =>
                array(
                    'currentState' => 'finished',
                    'g' => '1680438651524',
                    'perPage' => '50',
                    'page' => '1',
                    'state' => 'draft',
                ),
            5 =>
                array(
                    'currentState' => 'draft',
                    'g' => '1680514658980',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => '395999660375',
                    'warehouseId' => '11',
                ),
            6 =>
                array(
                    'currentState' => 'draft',
                    'g' => '1680598874818',
                    'state' => 'create',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/return-orders
             * method = GET
             * body = [{"currentState":"draft","g":"1680317284033","perPage":"50","page":"1"},{"currentState":"draft","g":"1680317284033","perPage":"50","page":"1","state":"confirmed"},{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL3VzZXJzLzgyNjkzL2xvZ2luIiwiaWF0IjoxNjgwNDM4NTI2LCJleHAiOjE2ODA1MjQ5MjYsIm5iZiI6MTY4MDQzODUyNiwianRpIjoiWjIycEdJemdEZ3FqODJQcyIsInN1YiI6IjgyNjkzIiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.tO5bdfsdg3WP4j_7bdQ-8t04E3Z4D5XjgGCcoxHShIk","language":"zh_CN"},{"currentState":"draft","g":"1680438642208","perPage":"50","page":"1","state":"finished"},{"currentState":"finished","g":"1680438651524","perPage":"50","page":"1","state":"draft"},{"currentState":"draft","g":"1680514658980","perPage":"50","page":"1","queryOrderId":"395999660375","warehouseId":"11"},{"currentState":"draft","g":"1680598874818","state":"create","perPage":"50","page":"1"}]
             */
            $response = $this->json('GET', 'home/return-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'postal_code' => '30324',
                            'state' => 'GA',
                            'city' => 'Northeast, Atlanta',
                            'street1' => '1609 North Pelham Road',
                            'contact_name' => 'Christine Hoskins',
                        ),
                    'shipping_channel_key' => 'PAC_SS',
                    'is_sigcon' => false,
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                ),
                        ),
                    'orderType' => 'return_order',
                ),
            1 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Julie Buesing',
                            'street1' => '37 Linden Ave',
                            'city' => 'Yorkville',
                            'state' => 'IL',
                            'postal_code' => '60560',
                            'phone' => '(708) 514-1387',
                        ),
                    'shipping_channel_key' => 'PAC_SS',
                    'is_sigcon' => false,
                    'ref_no' => '3326',
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                ),
                        ),
                    'orderType' => 'return_order',
                ),
            2 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'contact_name' => 'Bill Powell',
                            'street1' => '2817 Bret Ave.',
                            'city' => 'Salina',
                            'state' => 'KS',
                            'postal_code' => '67401',
                            'phone' => '7858278531',
                        ),
                    'shipping_channel_key' => 'UPS_GRD',
                    'ref_no' => 'indiegogo-113-return',
                    'shop_name' => 'indiegogo',
                    'is_package' => false,
                    'is_sigcon' => false,
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                ),
                        ),
                    'orderType' => 'return_order',
                ),
            3 =>
                array(
                    'consigneeAddress' =>
                        array(
                            'country' => 'US',
                            'street1' => '87 Green St',
                            'phone' => '5106730973',
                            'postal_code' => '12534-2344',
                            'contact_name' => 'Susan Foster',
                            'state' => 'NY',
                            'city' => 'Hudson',
                        ),
                    'shipping_channel_key' => 'PAC_SS',
                    'is_sigcon' => false,
                    'shop_name' => null,
                    'is_package' => false,
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 2,
                                    'key' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                ),
                        ),
                    'orderType' => 'return_order',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/return-orders
             * method = POST
             * body = [{"consigneeAddress":{"country":"US","postal_code":"30324","state":"GA","city":"Northeast, Atlanta","street1":"1609 North Pelham Road","contact_name":"Christine Hoskins"},"shipping_channel_key":"PAC_SS","is_sigcon":false,"items":[{"count":1,"key":"483527446218543104"}],"orderType":"return_order"},{"consigneeAddress":{"country":"US","contact_name":"Julie Buesing","street1":"37 Linden Ave","city":"Yorkville","state":"IL","postal_code":"60560","phone":"(708) 514-1387"},"shipping_channel_key":"PAC_SS","is_sigcon":false,"ref_no":"3326","items":[{"count":1,"key":"392227011164246016"}],"orderType":"return_order"},{"consigneeAddress":{"country":"US","contact_name":"Bill Powell","street1":"2817 Bret Ave.","city":"Salina","state":"KS","postal_code":"67401","phone":"7858278531"},"shipping_channel_key":"UPS_GRD","ref_no":"indiegogo-113-return","shop_name":"indiegogo","is_package":false,"is_sigcon":false,"items":[{"count":1,"key":"363200410661556224"}],"orderType":"return_order"},{"consigneeAddress":{"country":"US","street1":"87 Green St","phone":"5106730973","postal_code":"12534-2344","contact_name":"Susan Foster","state":"NY","city":"Hudson"},"shipping_channel_key":"PAC_SS","is_sigcon":false,"shop_name":null,"is_package":false,"items":[{"count":2,"key":"438218228188188672"}],"orderType":"return_order"}]
             */
            $response = $this->json('POST', 'home/return-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $address = factory(OrderAddress::class)->make();
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'price_table' => ['sum' => 1, 'items' => []],
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $returnOrder->shipFrom()->save($address);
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
             * url = /home/return-orders/481750864818737152
             * method = GET
             * body = [[],{"json":"true"}]
             */
            $response = $this->json('GET', 'home/return-orders/' . $returnOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $address = factory(OrderAddress::class)->make();
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'price_table' => ['sum' => 1, 'items' => []],
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $returnOrder->shipFrom()->save($address);
        $bodyList = array(
            0 =>
                array(
                    'ref_no' => '3326-R',
                    'remark' => null,
                    'shipping_channel_key' => 'PAC_SS',
                    'is_sigcon' => false,
                    'consigneeAddress' =>
                        array(
                            'contact_name' => 'Julie Buesing',
                            'country' => 'US',
                            'state' => 'IL',
                            'city' => 'Yorkville',
                            'street1' => '37 Linden Ave',
                            'street2' => null,
                            'street3' => null,
                            'postal_code' => '60560',
                            'phone' => '(708) 514-1387',
                        ),
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                ),
                        ),
                    'orderType' => 'return_order',
                ),
            1 =>
                array(
                    'ref_no' => '1Z585F520329299515',
                    'remark' => null,
                    'is_package' => false,
                    'shipping_channel_key' => 'PAC_SS',
                    'is_sigcon' => false,
                    'consigneeAddress' =>
                        array(
                            'contact_name' => 'DIKASUN',
                            'country' => 'US',
                            'state' => 'CA',
                            'city' => 'CHINO',
                            'street1' => '12345',
                            'street2' => '12345',
                            'street3' => '12345',
                            'postal_code' => '12345',
                            'phone' => null,
                        ),
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'count' => 1,
                                    'key' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                ),
                        ),
                    'orderType' => 'return_order',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/return-orders/483536973693325312
             * method = PATCH
             * body = [{"ref_no":"3326-R","remark":null,"shipping_channel_key":"PAC_SS","is_sigcon":false,"consigneeAddress":{"contact_name":"Julie Buesing","country":"US","state":"IL","city":"Yorkville","street1":"37 Linden Ave","street2":null,"street3":null,"postal_code":"60560","phone":"(708) 514-1387"},"items":[{"count":1,"key":"392227011164246016"}],"orderType":"return_order"},{"ref_no":"1Z585F520329299515","remark":null,"is_package":false,"shipping_channel_key":"PAC_SS","is_sigcon":false,"consigneeAddress":{"contact_name":"DIKASUN","country":"US","state":"CA","city":"CHINO","street1":"12345","street2":"12345","street3":"12345","postal_code":"12345","phone":null},"items":[{"count":1,"key":"435792973821775872"}],"orderType":"return_order"}]
             */
            $response = $this->json('PATCH', 'home/return-orders/' . $returnOrder->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $address = factory(OrderAddress::class)->make();
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'price_table' => ['sum' => 1, 'items' => []],
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $returnOrder->shipFrom()->save($address);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/return-orders/484564992465702912
             * method = DELETE
             * body = [[]]
             */
            $response = $this->json('DELETE', 'home/return-orders/' . $returnOrder->id, $body);
            $response->assertStatus(200);
        }
    }
}

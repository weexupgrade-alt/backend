<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\OrderAddress;
use App\ReturnOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnOrdersController.php
 */
class ReturnOrdersControllerTest extends FeatureTestCase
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
    public function testPutAway()
    {
        $bodyList = array(
            0 =>
                array(
                    'queryOrderId1' => 'R826932303240001',
                    'queryOrderId2' => 'R826932303240001',
                    'commit' => 'commit',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-orders/put-away
             * method = GET
             * body = [{"queryOrderId1":"R826932303240001","queryOrderId2":"R826932303240001","commit":"commit"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', $body);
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
                    'g' => '1680311114744',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680311114744',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => 'R826932303240001',
                ),
            2 =>
                array(
                    'g' => '1680311114744',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => 'R826932303240001',
                    'warehouseId' => '11',
                ),
            3 =>
                array(
                    'g' => '1680437100810',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '80000',
                    'warehouseId' => '1',
                    'queryState' => 'finished',
                ),
            4 =>
                array(
                    'g' => '1682042286252',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => null,
                    'warehouseId' => '3',
                    'queryUserId' => '82502',
                    'queryState' => 'finished',
                ),
            5 =>
                array(
                    'g' => '1682042286252',
                    'perPage' => '50',
                    'page' => '1',
                    'queryOrderId' => null,
                    'warehouseId' => '3',
                    'queryUserId' => '82502',
                    'reference' => 'sdfsdlkjfsdlkj',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-orders
             * method = GET
             * body = [{"g":"1680311114744","perPage":"50","page":"1"},{"g":"1680311114744","perPage":"50","page":"1","queryOrderId":"R826932303240001"},{"g":"1680311114744","perPage":"50","page":"1","queryOrderId":"R826932303240001","warehouseId":"11"},{"g":"1680437100810","perPage":"50","page":"1","queryUserId":"80000","warehouseId":"1","queryState":"finished"},{"g":"1682042286252","perPage":"50","page":"1","queryOrderId":null,"warehouseId":"3","queryUserId":"82502","queryState":"finished"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-orders', $body);
            $response->assertStatus(200);
        }
    }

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
                array(
                    'hideInventory' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-orders/483528755428593664
             * method = GET
             * body = [{"hideInventory":"true"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-orders/' . $returnOrder->id, $body);
            $response->assertStatus(200);
        }
    }
}

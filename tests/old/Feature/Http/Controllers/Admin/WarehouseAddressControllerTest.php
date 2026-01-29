<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/WarehouseAddressController.php
 */
class WarehouseAddressControllerTest extends FeatureTestCase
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
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680498029036',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-address
             * method = GET
             * body = [{"g":"1680498029036","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-address', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testEdit()
    {
        $warehouse = factory(Warehouse::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-address/1/edit
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-address/' . $warehouse->id . '/edit', $body);
            $response->assertStatus(200);
        }
    }

    public function testUpdate()
    {
        $warehouse = factory(Warehouse::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'code' => 'IL1',
                    'country' => 'US',
                    'contact_name' => 'PAC_IL',
                    'phone' => '7739402691',
                    'postal_code' => '60609',
                    'state' => 'IL',
                    'city' => 'Chicago',
                    'street1' => '1111 W 35th St',
                    'street2' => null,
                    'type' => 'official',
                    'gmt_offset' => 'gmt-6',
                    'active' => true,
                    'id' => $warehouse->id,
                    'created_at' => null,
                    'updated_at' => '2022-01-08T00:51:56.000000Z',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-address/1
             * method = PATCH
             * body = [{"code":"IL1","country":"US","contact_name":"PAC_IL","phone":"7739402691","postal_code":"60609","state":"IL","city":"Chicago","street1":"1111 W 35th St","street2":null,"type":"official","gmt_offset":"gmt-6","active":true,"id":1,"created_at":null,"updated_at":"2022-01-08T00:51:56.000000Z"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/warehouse-address/' . $warehouse->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSetDefaultAddress()
    {
        $warehouse = factory(Warehouse::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-address/set-default/3
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/warehouse-address/set-default/' . $warehouse->id, $body);
            $response->assertStatus(200);
        }
    }
}

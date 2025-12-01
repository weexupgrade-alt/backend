<?php

namespace Tests\Feature\Http\Controllers\Truck;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Truck/DeliveryOrdersAdminController.php
 */
class DeliveryOrdersAdminControllerTest extends FeatureTestCase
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
                    'g' => '1681564005399',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/truck-service/deliveries
             * method = GET
             * body = [{"g":"1681564005399","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/truck-service/deliveries', $body);
            $response->assertStatus(200);
        }
    }
}

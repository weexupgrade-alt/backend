<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/IndexController.php
 */
class IndexControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $this->hostUserLoginBefore([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'email_verify' => 1,
            'confirmed_clause' => true,
            'can_use_direct_order' => true,
            'can_use_return_plan' => true,
            'can_use_check_repair' => true,
            'can_use_truck_service' => true,
            'can_use_bulk_service' => true,
            'password' => Hash::make('test_user'),
            'remember_token' => str_random(10),
            "mobile_country_code" => 86,
            "phone" => "13333333333",
            "mobile" => "13333333333",
            "address" => "test address"
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'bulk-service', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testAmazonWarehouses()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/amazon-warehouses
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'bulk-service/amazon-warehouses', $body);
            $response->assertStatus(200);
        }
    }
}

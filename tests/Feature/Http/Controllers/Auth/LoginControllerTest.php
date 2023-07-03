<?php

namespace Tests\Feature\Http\Controllers\Auth;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Auth/LoginController.php
 */
class LoginControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testMe()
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
            'password' => Hash::make('test_user'),
            'remember_token' => str_random(10),
            "mobile_country_code" => 86,
            "phone" => "13333333333",
            "mobile" => "13333333333",
            "address" => "test address",
            "balance" => 0,
            "credit" => 0,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/me
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/me', $body);
            $response->assertStatus(200);
        }
    }
}

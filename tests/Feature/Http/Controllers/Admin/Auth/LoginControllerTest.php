<?php

namespace Tests\Feature\Http\Controllers\Admin\Auth;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/Auth/LoginController.php
 */
class LoginControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testLoginAsUser()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/users/82837/login
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/users/80000/login', $body);
            $response->assertStatus(200);
        }
    }

    public function testMe()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/me
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/me', $body);
            $response->assertStatus(200);
        }
    }
}

<?php

namespace Tests\Feature\Http\Controllers;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/HomeController.php
 */
class HomeControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        $this->mockMessageServer();
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testBar()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/bar
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/bar', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testPersonalTokens()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680313361045',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/personal-tokens
             * method = GET
             * body = [{"g":"1680313361045","perPage":"50","page":"1"}]
             */
            $response = $this->json('GET', 'home/personal-tokens', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testConfirmClause()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/confirm-clause
             * method = POST
             * body = [[]]
             */
            $response = $this->json('POST', 'home/confirm-clause', $body);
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
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home', $body);
            $response->assertStatus(200);
        }
    }
}

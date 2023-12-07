<?php

namespace Tests\Feature\Http\Controllers\Truck;

use App\AdminUser;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Truck/HomeController.php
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
        $user = User::find(80000);
        $this->signIn($user);
        foreach ($bodyList as $body) {
            /**
             * url = /truck-service
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'truck-service', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @group truck-reject
     * @return void
     */
    public function testCadRejectIndex()
    {
        $warehouse = factory(Warehouse::class)->create(["currency" => Warehouse::CURRENCY_CAD]);
        $user = User::find(80000);
        $user->confirmed_clause = true;
        $user->default_warehouse = $warehouse->id;
        $user->save();
        $this->signIn($user);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /truck-service/piers
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', '/truck-service', $body);
            $response->assertStatus(422);
            $response->assertSeeText("无权限，操作被拒绝，请联系管理员", $response->getContent());
        }
    }

    /**
     * @group truck-reject
     * @return void
     */
    public function testCadAllowIndex()
    {
        $user = User::find(80000);
        $user->confirmed_clause = true;
        $user->default_warehouse = 1;
        $user->save();
        $this->signIn($user);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /truck-service/piers
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', '/truck-service', $body);
            $response->assertStatus(200);
        }
    }
}

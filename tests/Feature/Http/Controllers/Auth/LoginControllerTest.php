<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\User;
use App\UserEmployee;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Auth/LoginController.php
 */
class LoginControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * @return void
     */
    public function testMe()
    {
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
            $response = $this->signIn($this->user)->json('GET', 'home/me', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * 测试子账号获得账号信息时，应当获得自己的默认仓库
     */
    public function testMeWhenEmployee()
    {
        $userWarehouse = $this->user->default_warehouse;
        $employee = factory(UserEmployee::class)->create(['user_id' => $this->user->id,
            'default_warehouse' => 100]);
        $response = $this->employeeSign($employee)->get(route('home.me'));
        $response->assertOk();
        $this->assertEquals($response->json('default_warehouse'), 100);
    }
}

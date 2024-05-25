<?php

namespace Tests\Feature\Home;

use App\Commodity;
use App\InventoryLog;
use App\User;
use App\UserEmployee;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class EmployeeLoginControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->mockUserPanel([]);
        $this->user = $user;
    }

    /**
     * 无效企业地址-登录失败
     */
    public function testLoginFailWithoutUserId()
    {
        $response = $this->postJson(route('ram-login', ['account_id' => 0]), [
            'username' => 'test',
            'password' => 'testPass',
            'user_id' =>  0,
        ]);

        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '无效企业地址',
            'code' => 0
        ]);
    }

    /**
     * 密码不正确-登录失败
     */
    public function testLoginPassworIncorrectFail()
    {
        $employeeUser = factory(UserEmployee::class)->create([
            'username' => 'ramtest',
            'password' => 'testPass',
            'user_id' => $this->user->id,
            'status' => true
        ]);

        $response = $this->postJson(route('ram-login', ['account_id' => app('hash_id')->encode($this->user->id)]), [
            'username' => $employeeUser->username,
            'password' => 'testPassx',
            'user_id' => app('hash_id')->encode($this->user->id),
        ]);

        $response->assertStatus(401);
    }
}

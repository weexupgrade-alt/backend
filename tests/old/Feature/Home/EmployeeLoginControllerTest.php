<?php

namespace Tests\Feature\Home;

use App\User;
use App\UserEmployee;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

class EmployeeLoginControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;
    private $employeeUser = null;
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

        $this->employeeUser = factory(UserEmployee::class)->create([
            'username' => 'ramtest',
            'password' => 'testPass',
            'user_id' => $this->user->id,
            'status' => true
        ]);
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
        $response = $this->postJson(route('ram-login', ['account_id' => app('hash_id')->encode($this->user->id)]), [
            'username' => $this->employeeUser->username,
            'password' => 'testPassx',
            'user_id' => app('hash_id')->encode($this->user->id),
        ]);

        $response->assertStatus(401);
    }

    /**
     * 登录成功
     */
    public function testLoginSuccess()
    {
        $response = $this->postJson(route('ram-login', ['account_id' => app('hash_id')->encode($this->user->id)]), [
            'username' => $this->employeeUser->username,
            'password' => 'testPass',
            'user_id' => app('hash_id')->encode($this->user->id),
        ]);

        $response->assertStatus(200);
    }

    /**
     * 子账号其他接口
     */
    public function testHomeRamMeSuccess()
    {
        $response = $this->postJson(route('ram-login', ['account_id' => app('hash_id')->encode($this->user->id)]), [
            'username' => $this->employeeUser->username,
            'password' => 'testPass',
            'user_id' => app('hash_id')->encode($this->user->id),
        ]);
        $response->assertStatus(200);

        // home.ram.me
        $token = json_decode($response->getContent(), true)['access_token'];
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ])
        ->get(route('home.ram.me'));
        $response->assertStatus(200);

        // 测试刷新 token
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ])
        ->post(route('home.ram.refresh'));
        $response->assertStatus(200);
    }

    /**
     * 测试抛出错误的情况
     */
    public function testGetEmpolyeeTokenFaild()
    {
        $res = UserEmployee::getUserEmployeeToken();
        $this->assertEquals(401, $res->getStatusCode());
    }

    /**
     * 子账号退出
     */
    public function testLogOutSuccess()
    {
        $response = $this->postJson(route('ram-login', ['account_id' => app('hash_id')->encode($this->user->id)]), [
            'username' => $this->employeeUser->username,
            'password' => 'testPass',
            'user_id' => app('hash_id')->encode($this->user->id),
        ]);
        $response->assertStatus(200);
        $token = json_decode($response->getContent(), true)['access_token'];

        // 测试退出
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ])
        ->delete(route('home.ram.logout'));
        $response->assertStatus(200);
    }
}

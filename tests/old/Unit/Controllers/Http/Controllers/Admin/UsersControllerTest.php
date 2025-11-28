<?php

namespace Http\Controllers\Admin;

use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\Traits\SignIn;

class UsersControllerTest extends \Tests\old\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @group test-users-index
     * @return void
     */
    public function testUsersIndex()
    {
        $this->adminSignIn()->get(route('admin.users.index'))->assertOk();
        $this->adminSignIn()->get(route('admin.users.index', [
            'currency' => Warehouse::CURRENCY_USD
        ]))->assertOk();
    }

    public function testIndexWithUsersFilter()
    {
        // check if the userIds is not an integer array
        $this->adminSignIn()->get(route('admin.users.index', [
            'userIds' => "ajtoew"
        ]))->assertStatus(400);

        $user1 = factory(User::class)->create();
        $user2 = factory(User::class)->create();

        // check if query multi users
        $testResponse = $this->adminSignIn()->get(route('admin.users.index', [
            'userIds' => implode(',', [$user1->id, 80000])
        ]));
        $testResponse->assertSee(80000);
        $testResponse->assertSee($user1->id);
        $testResponse->assertDontSee($user2->id);
    }
}

<?php

namespace Tests\Workflow;

use App\AdminUser;
use App\Services\UserPanel\UserPanelService;
use App\User;
use Tests\TestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;

class WorkflowTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', now());
        }
        // 默认插入的数据
        $this->seed(TestingSeeder::class);
        // MOCK 用户面板服务;
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getOneDiscount')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'id' => 80000 ,
                'username' => 'test_user',
                'email' => 'test_user@gmail.com',
                'credit' => 10000,
                'currency' => 'dollar',
                'balance' => 0,
                'status' =>  'active',
            ]);
        });
    }
    /**
     * 携带用户的信息去请求
     * 如果没有传入用户，创建一个用户
     */
    public function requestWithUser(User $user = null): TestCase
    {
        if (!empty($user)) { //如果有传user，则按照这个 user 登录
            $loginUser = $user;
        } else {
            $loginUser = User::find(80000);
        }
        $token = auth()->login($loginUser);
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }


    /**
     * 模拟管理员登录
     */
    public function requestWithAdmin(AdminUser $adminUser = null): TestCase
    {
        if (empty($adminUser)) { //如果有传user，则按照这个 user 登录
            $adminUser = AdminUser::find(1); //默认用 deepdevelop 这个管理员
        }
        $token = auth()->login($adminUser);
        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
    }
}

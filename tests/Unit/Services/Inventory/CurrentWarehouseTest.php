<?php

namespace Tests\Unit\Services\Inventory;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\CurrentWarehouse;
use App\Services\Inventory\Logger\BulkWarehouseInventoryBuilder;
use App\User;
use App\UserEmployee;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\FeatureTestCase;
use Tests\TestCase;

class CurrentWarehouseTest extends FeatureTestCase
{
    use RefreshDatabase;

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
     *  当子账号请求时，应当获得子账号的默认仓库
     */
    public function testCurrentWarehouseWithEmployee()
    {

        $employee = factory(UserEmployee::class)->create([
            'user_id' => $this->user->id,
            'default_warehouse' => 100
        ]);
        $this->actingAs($this->user);

        // 模拟非管理员用户登录
        Auth::shouldReceive('guard')
            ->with('admin')
            ->once()
            ->andReturnSelf()
            ->shouldReceive('check')
            ->once()
            ->andReturn(false);

        // 模拟用户登录
        Auth::shouldReceive('check')
            ->once()
            ->andReturn(true);

        // 并且能拿到 employee_token
        Auth::shouldReceive('guard')
            ->with('web')
            ->andReturnSelf()
            ->shouldReceive('getPayload')
            ->andReturn(['employee_token' => 'token']);

        // 模拟 子账号 token 能找到对应的子账号
        Auth::shouldReceive('guard')
            ->with('user_employee')
            ->andReturnSelf()
            ->shouldReceive('setToken')
            ->with('token')
            ->andReturnSelf()
            ->shouldReceive('user')
            ->andReturn($employee);

        $this->assertEquals(100, CurrentWarehouse::currentWarehouse());
    }
}

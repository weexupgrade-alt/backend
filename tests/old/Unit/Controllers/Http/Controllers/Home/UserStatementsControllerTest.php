<?php

namespace Http\Controllers\Home;

use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use App\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\Traits\SignIn;

class UserStatementsControllerTest extends \Tests\old\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    private $mockUserServiceWithResponseClass;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AdminUserSeeder::class);
        $this->seed(TestingSeeder::class);

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @group home-user-statements-bill
     * @return void
     */
    public function testBill()
    {
        $this->mock('user_panel', function ($mock) {
            $mock->shouldReceive('getBills')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('beforeRequestParamsHandle')->withAnyArgs()->andReturn([]);
        });

        $user = User::query()->first();
        $this->signIn($user)->get(route('home.user-statements.bill'))->assertOk();
        $this->signIn($user)->get(route('home.user-statements.bill', [
            'currency' => Warehouse::CURRENCY_USD
        ]))->assertOk();
    }

    /**
     * 测试beforeRequestParamsHandle函数在CLIENT的情况下是否会自动根据用户仓库添加Currency字段
     * @group user-panel
     * @return void
     */
    public function testItTestClientStatementsOk()
    {
        $user = User::query()->first();

        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');

        // 修改用户默认仓库，在此尝试获取
        $testWarehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD
        ]);
        $user->default_warehouse = $testWarehouse->id;
        $user->save();
        $this->signIn($user);

        // 测试默认情况
        $query = [
            'query' => [

            ],
        ];
        $userPanel->beforeRequestParamsHandle('GET', $query, 'CLIENT');
        $this->assertEquals(Warehouse::CURRENCY_CAD, $query['query']['currency']);

        $query = [
            'query' => [
                'currency' => Warehouse::CURRENCY_USD,
            ]
        ];
        $userPanel->beforeRequestParamsHandle('GET', $query, 'CLIENT');
        $this->assertEquals(Warehouse::CURRENCY_USD, $query['query']['currency']);
    }
}

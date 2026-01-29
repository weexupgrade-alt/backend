<?php

namespace Tests;

use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Mockery;
use Tests\Helper\CommodityWarehouseHelper;
use Tests\Helper\ResetPanelUser;
use Tests\Traits\CreatesApplication;
use Tests\Traits\MockData;

/**
 * @method resetPanelUser()
 */
abstract class TestCase extends BaseTestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as protected baseBeginDatabaseTransaction;
    }
    use CreatesApplication;
    use CommodityWarehouseHelper;
    use MockData;


    protected static $databaseMigrated = false;

    public $user;

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        // 使用静态变量确保迁移只执行一次
        // 使用 self:: 而不是 static:: 确保访问的是 FeatureTestCase 的静态变量
        if (!self::$databaseMigrated) {
            $this->artisan('migrate:fresh', [
                '--env' => 'testing'
            ]);

            $this->seed(TestingSeeder::class);
            self::$databaseMigrated = true;
        }

        // 在基础数据准备好后再开启事务，避免自动回滚把基线数据撤销
        $this->baseBeginDatabaseTransaction();

        $user = User::query()->first();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    protected function tearDown(): void
    {
        $config = app('config');
        $AliLog = app('AliLog');
        $env = app('env');
        parent::tearDown();
        app()->instance('config', $config);
        app()->instance('AliLog', $AliLog);
        app()->instance('env', $env);
    }

    protected function setUpTraits()
    {
        $uses = parent::setUpTraits();
        if (isset($uses[ResetPanelUser::class])) {
            $this->resetPanelUser();
        }
    }

    /**
     * Call protected/private method of a class.
     *
     * @param  object  &$object
     * @param  string  $methodName
     * @param  array  $parameters
     * @return mixed
     */
    public function invokePrivateMethod(&$object, $methodName, array $parameters = [])
    {
        $reflection = new \ReflectionClass(get_class($object));
        $method = $reflection->getMethod($methodName);
        $method->setAccessible(true);

        return $method->invokeArgs($object, $parameters);
    }

    /**
     * Set protected/private property of a class.
     *
     * @param  object  &$object
     * @param  string  $propertyName
     * @param  mixed  $value
     * @return void
     */
    public function setPrivateValue(&$object, string $propertyName, $value)
    {
        $reflection = new \ReflectionClass(get_class($object));
        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);

        $property->setValue($object, $value);
    }

    /**
     * Get protected/private property of a class.
     *
     * @param  object  &$object
     * @param  string  $propertyName
     * @return mixed
     */
    public function getPrivateValue(&$object, string $propertyName)
    {
        $reflection = new \ReflectionClass(get_class($object));
        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);

        return $property->getValue($object);
    }

    /**
     * 覆盖 trait 的同名方法，避免在 setUpTraits 阶段提前开启事务
     */
    protected function beginDatabaseTransaction()
    {
        // no-op, 改为在 setUp 末尾由 baseBeginDatabaseTransaction 手动开启
    }


        /**
     * mock user_panel
     * @param array $userInfo 用户数据数组
     * @param array $mockParam 需要 mock 的方法和返回数据 [ 'methodName' => [ 'args' => [], 'return' => [],'skip' => false ] ]
     * @return void
     */
    public function mockUserPanel(array $userInfo = [], array $mockParam = [])
    {
        $chargeNamesMockData = $this->getChargeNamesMockData();
        $mock = Mockery::mock(UserPanelService::class)->makePartial();
        // 用户返回wallets钱包字段
        if (empty($userInfo['wallets'])) {
            $userInfo['wallets'] = [];
        }

        // 返回余额
        if (empty($userInfo['balance'])) {
            $userInfo['balance'] = random_int(100, 1000);
        }

        // 返回信用额度
        if (empty($userInfo['credit'])) {
            $userInfo['credit'] = random_int(100, 1000);
        }

        $defaultParam = [
            'pushUser' => ['return' => []],
            'getVendorConfig' => ['return' => []],
            'getDiscount' => ['return' => null],
            'pay' => ['return' => null],
            'charge' => ['return' => null],
            'getUser' => ['return' => $userInfo],
            'getUsers' => [
                'return' => User::query()->limit(10)->get()
                            ->map(function (User $user) {
                                $user->status = 'active';
                                $user->balance = \random_int(100, 10000);
                            })->toArray()
            ],
            'getStatements' => ['return' => null],
            'statementsExport' => ['return' => null],
            'changeUserStatus' => ['return' => null],
            'updateUserInfo' => ['return' => null],
            'getBills' => ['return' => null],
            'getChargeNames' => ['return' => $chargeNamesMockData],
            'getChargePackages' => ['return' => []],
            'beforeRequestParamsHandle' => ['return' => null],
            'getSurchargeNames' => ['return' => ['outbound_order' => [['name' => '运费']],'custom' => [['name' => '自定义费用']]]]
        ];
        $merged = array_merge($defaultParam, $mockParam);
        foreach ($merged as $key => $value) {
            $return = isset($value['return']) ? $value['return'] : [];
            if (isset($value['skip']) && $value['skip']) {
                // 若在 defaultParam 中设置了 mock 方法，可以在传入的 mockParam 中设置 skip => true 来跳过
                continue;
            }
            if (isset($value['args'])) {
                $mock->shouldReceive($key)->withArgs($value['args'])->andReturn($return);
            } else {
                $mock->shouldReceive($key)->withAnyArgs()->andReturn($return);
            }
        }
        $this->instance('user_panel', $mock);
    }
}

<?php

namespace Tests;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Helper\CommodityWarehouseHelper;
use Tests\Helper\ResetPanelUser;
use Tests\Traits\CreatesApplication;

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


    protected static $databaseMigrated = false;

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
}

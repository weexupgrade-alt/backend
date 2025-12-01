<?php

namespace Tests\old;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\old\Helper\CommodityWarehouseHelper;
use Tests\old\Helper\ResetPanelUser;
use Tests\old\Traits\CreatesApplication;
use Tests\TestResponse;

/**
 * @method resetPanelUser()
 */
abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use CommodityWarehouseHelper;

    protected function setUp(): void
    {
        parent::setUp();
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
}

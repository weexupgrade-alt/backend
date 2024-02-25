<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Lauthz\Facades\Enforcer;
use Tests\Helper\ResetPanelUser;
use Tests\Traits\CreatesApplication;

/**
 * @method resetPanelUser()
 */
abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // 插入一条鉴权策略，避免策略表为空时程序报错
        Enforcer::addPermissionForUser(
            'r_test',
            '0',
            'test',
            'r.admin_rule.password_verify == 1',
            'allow'
        );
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
     * Test that the response contains an ObjectDeleted response.
     *
     * @param  TestResponse  $response
     * @param  int  $id
     */
    public function expectObjectDeleted(TestResponse $response, int $id)
    {
        $response->assertStatus(200);

        $response->assertJson([
            'deleted' => true,
            'id' => $id,
        ]);
    }
}

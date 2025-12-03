<?php

namespace Tests\old\Unit\Jobs;

use App\Exceptions\LogicException;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart

class ZiptoJobTest extends UnitTestCase
{
    /**
     * 测试配置验证 - timeout 必须是正整数
     */
    public function testAssertJobConfigValidWithInvalidTimeout()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('的 $timeout 必须是正整数');

        $job = new TestZiptoJobWithInvalidTimeout();
        $job->handle();
    }

    /**
     * 测试配置验证 - timeout 为 0 时抛出异常
     */
    public function testAssertJobConfigValidWithZeroTimeout()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('的 $timeout 必须是正整数');

        $job = new TestZiptoJobWithZeroTimeout();
        $job->handle();
    }

    /**
     * 测试配置验证 - tries 必须是正整数
     */
    public function testAssertJobConfigValidWithInvalidTries()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('的 $tries 必须是正整数');

        $job = new TestZiptoJobWithInvalidTries();
        $job->handle();
    }

    /**
     * 测试配置验证 - backoff 整数值必须大于 0
     */
    public function testAssertJobConfigValidWithZeroBackoff()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('的 $backoff 整数值必须大于 0');

        $job = new TestZiptoJobWithZeroBackoff();
        $job->handle();
    }

    /**
     * 测试配置验证 - backoff 数组不能为空
     */
    public function testAssertJobConfigValidWithEmptyBackoffArray()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('的 $backoff 数组不能为空');

        $job = new TestZiptoJobWithEmptyBackoffArray();
        $job->handle();
    }

    /**
     * 测试配置验证 - 所有配置都合法时通过
     */
    public function testAssertJobConfigValidWithValidConfig()
    {
        $job = new TestZiptoJobValid();
        $job->handle();

        // 如果没有抛出异常，说明配置验证通过
        $this->assertTrue(true);
    }

    /**
     * 测试 backoff 为整数时配置验证通过
     */
    public function testAssertJobConfigValidWithIntegerBackoff()
    {
        $job = new TestZiptoJobWithIntegerBackoff();
        $job->handle();

        $this->assertTrue(true);
    }

    /**
     * 测试 backoff 为数组时配置验证通过
     */
    public function testAssertJobConfigValidWithArrayBackoff()
    {
        $job = new TestZiptoJobWithArrayBackoff();
        $job->handle();

        $this->assertTrue(true);
    }

    /**
     * 测试任务执行流程 - 验证失败时不重试
     */
    public function testHandleWithValidationFailure()
    {
        $job = new TestZiptoJobWithValidationFailure();

        // 验证失败时不应该抛出异常（因为被捕获了）
        $job->handle();

        // 验证 validate 方法被调用
        $this->assertTrue($job->validateCalled);
        // 验证 onInvalid 方法被调用
        $this->assertTrue($job->onInvalidCalled);
        // 验证 process 方法未被调用
        $this->assertFalse($job->processCalled);
    }

    /**
     * 测试任务执行流程 - process 抛出异常时重新抛出
     */
    public function testHandleWithProcessFailure()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Process failed');

        $job = new TestZiptoJobWithProcessFailure();
        $job->handle();
    }

    /**
     * 测试任务执行流程 - process 成功执行
     */
    public function testHandleWithSuccessfulProcess()
    {
        $job = new TestZiptoJobSuccess();
        $job->handle();

        // 验证钩子方法被正确调用
        $this->assertTrue($job->validateCalled);
        $this->assertTrue($job->beforeHandleCalled);
        $this->assertTrue($job->processCalled);
        $this->assertTrue($job->afterHandleCalled);
        $this->assertFalse($job->onInvalidCalled);
        $this->assertFalse($job->onFailureCalled);
    }

    /**
     * 测试 afterHandle 钩子抛出异常时不影响任务成功状态
     */
    public function testHandleWithAfterHandleException()
    {
        $job = new TestZiptoJobWithAfterHandleException();

        // afterHandle 抛出异常不应该导致整个任务失败
        $job->handle();

        $this->assertTrue($job->processCalled);
        $this->assertTrue($job->afterHandleCalled);
    }

    /**
     * 测试 beforeHandle 钩子抛出异常时任务失败
     */
    public function testHandleWithBeforeHandleException()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('BeforeHandle failed');

        $job = new TestZiptoJobWithBeforeHandleException();
        $job->handle();
    }

    /**
     * 测试 failed 方法被正确调用
     */
    public function testFailedMethodCalled()
    {
        $job = new TestZiptoJobSuccess();
        $exception = new \Exception('Test exception');

        $job->failed($exception);

        $this->assertTrue($job->failedCalled);
    }

    /**
     * 测试 getJobName 返回任务名称
     */
    public function testGetJobName()
    {
        $job = new TestZiptoJobSuccess();

        $this->assertEquals('TestZiptoJobSuccess', $job->getJobName());
    }
}

// 测试用的具体实现类

/**
 * 有效的配置
 */
class TestZiptoJobValid extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = [10, 20, 30];

    public bool $validateCalled = false;
    public bool $processCalled = false;

    protected function validate(): void
    {
        $this->validateCalled = true;
    }

    protected function process(): void
    {
        $this->processCalled = true;
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobValid';
    }
}

/**
 * timeout 为负数
 */
class TestZiptoJobWithInvalidTimeout extends \App\Jobs\ZiptoJob
{
    public int $timeout = -1;
    public int $tries = 3;
    public array|int $backoff = 10;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithInvalidTimeout';
    }
}

/**
 * timeout 为 0
 */
class TestZiptoJobWithZeroTimeout extends \App\Jobs\ZiptoJob
{
    public int $timeout = 0;
    public int $tries = 3;
    public array|int $backoff = 10;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithZeroTimeout';
    }
}

/**
 * tries 为负数
 */
class TestZiptoJobWithInvalidTries extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = -1;
    public array|int $backoff = 10;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithInvalidTries';
    }
}


/**
 * backoff 整数为 0
 */
class TestZiptoJobWithZeroBackoff extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 0;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithZeroBackoff';
    }
}

/**
 * backoff 数组为空
 */
class TestZiptoJobWithEmptyBackoffArray extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = [];

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithEmptyBackoffArray';
    }
}

/**
 * backoff 为整数
 */
class TestZiptoJobWithIntegerBackoff extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 10;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithIntegerBackoff';
    }
}

/**
 * backoff 为数组
 */
class TestZiptoJobWithArrayBackoff extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = [10, 20, 30];

    protected function validate(): void
    {
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithArrayBackoff';
    }
}

/**
 * 验证失败
 */
class TestZiptoJobWithValidationFailure extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 10;

    public bool $validateCalled = false;
    public bool $processCalled = false;
    public bool $onInvalidCalled = false;

    protected function validate(): void
    {
        $this->validateCalled = true;
        throw new \Exception('Validation failed');
    }

    protected function process(): void
    {
        $this->processCalled = true;
    }

    protected function onInvalid(\Throwable $exception): void
    {
        $this->onInvalidCalled = true;
        parent::onInvalid($exception);
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithValidationFailure';
    }
}

/**
 * process 执行失败
 */
class TestZiptoJobWithProcessFailure extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 10;

    public bool $onFailureCalled = false;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
        throw new \Exception('Process failed');
    }

    protected function onFailure(\Throwable $exception): void
    {
        $this->onFailureCalled = true;
        parent::onFailure($exception);
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithProcessFailure';
    }
}

/**
 * 成功执行
 */
class TestZiptoJobSuccess extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 10;

    public bool $validateCalled = false;
    public bool $beforeHandleCalled = false;
    public bool $processCalled = false;
    public bool $afterHandleCalled = false;
    public bool $onInvalidCalled = false;
    public bool $onFailureCalled = false;
    public bool $failedCalled = false;

    protected function validate(): void
    {
        $this->validateCalled = true;
    }

    protected function beforeHandle(): void
    {
        $this->beforeHandleCalled = true;
    }

    protected function process(): void
    {
        $this->processCalled = true;
    }

    protected function afterHandle(): void
    {
        $this->afterHandleCalled = true;
    }

    protected function onInvalid(\Throwable $exception): void
    {
        $this->onInvalidCalled = true;
        parent::onInvalid($exception);
    }

    protected function onFailure(\Throwable $exception): void
    {
        $this->onFailureCalled = true;
        parent::onFailure($exception);
    }

    public function failed(\Throwable $exception): void
    {
        $this->failedCalled = true;
        parent::failed($exception);
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobSuccess';
    }
}

/**
 * afterHandle 抛出异常
 */
class TestZiptoJobWithAfterHandleException extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 10;

    public bool $processCalled = false;
    public bool $afterHandleCalled = false;

    protected function validate(): void
    {
    }

    protected function process(): void
    {
        $this->processCalled = true;
    }

    protected function afterHandle(): void
    {
        $this->afterHandleCalled = true;
        throw new \Exception('AfterHandle failed');
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithAfterHandleException';
    }
}

/**
 * beforeHandle 抛出异常
 */
class TestZiptoJobWithBeforeHandleException extends \App\Jobs\ZiptoJob
{
    public int $timeout = 60;
    public int $tries = 3;
    public array|int $backoff = 10;

    protected function validate(): void
    {
    }

    protected function beforeHandle(): void
    {
        throw new \Exception('BeforeHandle failed');
    }

    protected function process(): void
    {
    }

    public function getJobName(): string
    {
        return 'TestZiptoJobWithBeforeHandleException';
    }
}

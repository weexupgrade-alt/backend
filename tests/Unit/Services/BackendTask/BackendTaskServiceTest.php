<?php

namespace Tests\Unit\Services\BackendTask;

use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;
use App\BackendTask;
use App\Helper;
use App\User;
use App\Services\BackendTask\BackendTaskService;
use App\Services\BackendTask\BTaskCreateManifests;
use App\Services\Lock\LockDefine;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Cache;
use App\Services\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\AliLog;

class BackendTaskServiceTest extends TestCase
{
    private $user;
    private array $targets;
    private $originParams;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = factory(User::class)->make();
        $this->targets = ['target'];
        $this->originParams = [];
    }

    /**
     * 任务拿锁失败
     */
    public function testGetLockFailed()
    {
        // 占锁
        Cache::lock(LockDefine::backendTaskUser($this->user), 50)->get();
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前有相同类型的任务正在创建中，请重试。');
        BTaskOutboundOrdersConfirm::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 任务仅允许实体类进行创建
     */
    public function testCanOnlyRunInConcreteClass()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('can run only in concrete class.');
        BackendTaskService::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试任务不支持该用户类型
     */
    public function testUserTypeNotSupported()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(BackendTaskService::class . 'this user type is not supported.');
        BTaskCreateManifests::makeNew($this->targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量为零
     */
    public function testTargetsIsZero()
    {
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为0。');
        $targets = [];
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $this->originParams);
    }

    /**
     * 测试目标数量超过最大值限制
     */
    public function testMaxTargetsNum()
    {
        $originTotal = BackendTaskService::$maxTargetsNum + 1;
        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('当前可执行的标的数目为' . $originTotal . '，数目过大，请缩小筛选范围。');
        $targets = array_fill(0, $originTotal, 'target');
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $this->originParams);
    }


    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testIsSubsequenceTask()
    {
        $originParams['isSubsequenceTask'] = true;
        $targets = ['target'];
        BTaskOutboundOrdersConfirm::makeNew($targets, $this->user, $originParams);
        $this->assertFileExists(storage_path('logs/backend_task.log'));
        $this->assertStringContainsString(
            'isSubsequenceTask=true. count=' . count($targets),
            file_get_contents(storage_path('logs/backend_task.log'))
        );
    }
}

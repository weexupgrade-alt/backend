<?php

namespace Tests\old\Unit\Services\BackendTask;

use App\AdminUser;
use App\BackendTask;
use App\Exceptions\LogicException;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;

// phpcs:ignoreFile
class BTaskAdminBatchOutboundOrderPrintLabelsTest extends TestCase
{
    use DatabaseTransactions;

    public function testMakeNew()
    {
        $this->seed(AdminUserSeeder::class);
        $loginUser = AdminUser::find('1');
        $taskHash = md5('BTaskAdminBatchOutboundOrderPrintLabelsTest');
        $ids = [1];

        BTaskAdminBatchOutboundOrderPrintLabels::makeNew($ids, $loginUser, ['taskHash' => $taskHash]);
        $task = BackendTask::query()->whereJsonContains('params', ['taskHash' => $taskHash])->first();
        $this->assertNotNull($task);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("当前在各管理员中已经有一个同类型的批量操作在进行中，请稍后再试");
        BTaskAdminBatchOutboundOrderPrintLabels::makeNew($ids, $loginUser, ['taskHash' => $taskHash]);
    }

    public function testvalidTargetsQuery()
    {

        $query = AdminUser::query();
        $result = BTaskAdminBatchOutboundOrderPrintLabels::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public static function callMethod($obj, $name, array $args)
    {
        $class = new \ReflectionClass($obj);
        $method = $class->getMethod($name);
        $method->setAccessible(true);
        return $method->invokeArgs($obj, $args);
    }

    public function testDoJob()
    {
        $targetId = 0;
        $target = null;

        $fakeClass = new FakeClass();
        $result = $fakeClass->doJobTest($targetId, $target);
        $this->assertEquals(0, $result);
    }
}

class FakeClass extends BTaskAdminBatchOutboundOrderPrintLabels
{
    public function __construct()
    {
        parent::__construct([]);
    }
    public function doJobTest($targetId, $target)
    {
        return parent::doJob($targetId, $target);
    }
}

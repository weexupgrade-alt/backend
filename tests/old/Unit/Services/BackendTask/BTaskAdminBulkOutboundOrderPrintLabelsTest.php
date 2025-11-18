<?php

namespace Tests\old\Unit\Services\BackendTask;

use App\AdminUser;
use App\BackendTask;
use App\Exceptions\LogicException;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;

// phpcs:ignoreFile
class BTaskAdminBulkOutboundOrderPrintLabelsTest extends TestCase
{
    use DatabaseTransactions;

    public function testMakeNew()
    {
        $this->seed(AdminUserSeeder::class);
        $loginUser = AdminUser::find('1');
        $taskHash = md5('BTaskAdminBulkOutboundOrderPrintLabelsTest');
        $ids = [1];

        BTaskAdminBulkOutboundOrderPrintLabels::makeNew($ids, $loginUser, ['taskHash' => $taskHash]);
        $task = BackendTask::query()->whereJsonContains('params', ['taskHash' => $taskHash])->first();
        $this->assertNotNull($task);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("当前在各管理员中已经有一个同类型的批量操作在进行中，请稍后再试");
        BTaskAdminBulkOutboundOrderPrintLabels::makeNew($ids, $loginUser, ['taskHash' => $taskHash]);
    }

    public function testvalidTargetsQuery()
    {

        $query = AdminUser::query();
        $result = BTaskAdminBulkOutboundOrderPrintLabels::validTargetsQuery($query);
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

        $fakeClass = new FakeClass3();
        $result = $fakeClass->doJobTest($targetId, $target);
        $this->assertEquals(0, $result);
    }
}

class FakeClass3 extends BTaskAdminBulkOutboundOrderPrintLabels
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

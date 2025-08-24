<?php

namespace Tests\Unit\Services\Business\AsyncTask\Handlers;

use App\Http\Controllers\Home\CommoditiesController;
use App\Http\Requests\Traits\CommoditiesController\IndexRequest;
use App\Services\Business\AsyncTask\Handlers\CommoditiesAdminTaskHandler;
use App\Services\Business\AsyncTask\Handlers\CommoditiesClientTaskHandler;
use App\Services\Business\AsyncTask\Handlers\InboundOrdersAdminTaskHandler;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;
use Mockery;

// @codingStandardsIgnoreStart
class CommoditiesAdminTaskHandlerTest extends TestCase
{
    use RefreshDatabase;
    
    private CommoditiesAdminTaskHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->handler = new CommoditiesAdminTaskHandler();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * @test
     * @group AsyncTaskHandlers
     * @return void
     */
    public function testGetTaskDataWithMissingUserId()
    {
        // 创建缺少 UserId 的请求
        $request = new Request([
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
        ]);

        // 期望抛出异常
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('AdminUserId is required');

        // 执行测试
        $data = $this->handler->getTaskData($request);
        $data = $data->getData(true);
        $this->assertEquals(200, $data['code']);
    }

    /**
     * @test
     * @group AsyncTaskHandlers
     * @return void
     */
    public function testGetTaskDataWithNonExistentUser()
    {
        // 创建包含不存在用户ID的请求
        $request = new Request([
            'UserId' => 999999,
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
        ]);

        // 期望抛出异常
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('AdminUserId is required');

        // 执行测试
        $data = $this->handler->getTaskData($request);
        $data = $data->getData(true);
        $this->assertEquals(200, $data['code']);
    }


    /**
     * @test
     * @group AsyncTaskHandlers
     * @return void
     */
    public function testGetExportDataWithNonExistentUser()
    {
        $request = new Request([
            'UserId' => 999999,
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
            'AdminUserId' => 1,
        ]);

        $orderIds = '1,2,3';

        $data = $this->handler->getExportData($request, $orderIds);
        $this->assertIsObject($data);
    }
}
// @codingStandardsIgnoreEnd

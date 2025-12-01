<?php

namespace Tests\old\Unit\Services\Business\AsyncTask\Handlers;

use App\Services\Business\AsyncTask\Handlers\InventoryLogTaskHandler;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Mockery;
use Tests\old\TestCase;

// @codingStandardsIgnoreStart
class InventoryLogTaskHandlerTest extends TestCase
{
    use RefreshDatabase;

    private InventoryLogTaskHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->handler = new InventoryLogTaskHandler();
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
        $this->expectExceptionMessage('UserId is required');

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
        $this->expectExceptionMessage('User not found');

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
    public function testGetTaskDataWithNonExistentUser2()
    {
        $request = new Request([
            'UserId' => 80000,
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
        ]);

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
    public function testGetExportDataWithMissingUserId()
    {
        // 创建缺少 UserId 的请求
        $request = new Request([
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
        ]);

        $orderIds = '1,2,3';

        // 期望抛出异常
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('UserId is required');

        // 执行测试
        $data = $this->handler->getExportData($request, $orderIds);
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
        // 创建包含不存在用户ID的请求
        $request = new Request([
            'UserId' => 999999,
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
        ]);

        $orderIds = '1,2,3';

        // 期望抛出异常
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('User not found');

        // 执行测试
        $data = $this->handler->getExportData($request, $orderIds);
        $data = $data->getData(true);
        $this->assertEquals(200, $data['code']);
    }

    /**
     * @test
     * @group AsyncTaskHandlers
     * @return void
     */
    public function testGetExportDataWithNonExistentUser2()
    {
        // 创建包含不存在用户ID的请求
        $request = new Request([
            'UserId' => 80000,
            'SKU' => 'TEST-SKU',
            'warehouseId' => 1,
        ]);

        $orderIds = '1,2,3';
        // 执行测试
        $data = $this->handler->getExportData($request, $orderIds);
        $this->assertIsArray($data);
    }
}
// @codingStandardsIgnoreEnd

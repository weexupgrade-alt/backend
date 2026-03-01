<?php

namespace Tests\Feature\Console\SfExpress;

use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfInboundOrdersService;
use App\User;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\FeatureTestCase;

class SfInboundOrderRepushTest extends FeatureTestCase
{
    use WithFaker;

    /**
     * @group SfExpress
     * 测试重新推送命令 - 成功场景
     */
    public function testSuccess()
    {
        // 1. 创建一个 SfInboundOrder
        $user = factory(User::class)->create();
        $sfUser = factory(SfUser::class)->create(['user_id' => 80000]);

        $sfInboundOrder = SfInboundOrder::create([
            'user_id' => 80000,
            'sf_user_id' => $sfUser->id,
            'transaction_id' => 'tx_123456',
            'company_code' => 'C001',
            'warehouse_code' => 'W001',
            'receipt_id' => 'R001',
            'erp_order' => 'E001',
            'erp_order_type' => 'T001',
            'sf_order_type' => '10',
            'vendor_code' => 'V001',
            'scheduled_receipt_date' => now(),
            'transport_type' => 1,
            'details' => [],
            'inbound_order_id' => null, // 确保没有关联系统入库单
        ]);

        // 2. Mock SfInboundOrdersService
        $serviceMock = Mockery::mock(SfInboundOrdersService::class);
        
        // 期望 storeInboundOrder 方法被调用一次
        $serviceMock->shouldReceive('storeInboundOrder')
            ->once()
            ->withAnyArgs();

        // 绑定到容器
        $this->app->instance(SfInboundOrdersService::class, $serviceMock);

        // 3. 执行命令
        $this->artisan('sf:repush-inbound-order', ['ids' => [$sfInboundOrder->id]])
            ->expectsOutput("正在处理入库单 ID: {$sfInboundOrder->id}")
            ->expectsOutput("入库单 ID: {$sfInboundOrder->id} 推送成功")
            ->assertExitCode(0);
    }

    /**
     * @group SfExpress
     * 测试重新推送命令 - 入库单不存在
     */
    public function testHandleFailsWhenInboundOrderNotFound()
    {
        $id = 999999;

        // 执行命令
        $this->artisan('sf:repush-inbound-order', ['ids' => [$id]])
            ->expectsOutput("入库单 ID: {$id} 不存在，跳过")
            ->assertExitCode(0);
    }

    /**
     * @group SfExpress
     * 测试重新推送命令 - 入库单已关联系统入库单
     */
    public function testHandleSkipsWhenInboundOrderAlreadyLinked()
    {
        $user = factory(User::class)->create();
        $sfUser = factory(SfUser::class)->create(['user_id' => 80000]);

        $sfInboundOrder = SfInboundOrder::create([
            'user_id' => 80000,
            'sf_user_id' => $sfUser->id,
            'transaction_id' => 'tx_123456_linked',
            'company_code' => 'C001',
            'warehouse_code' => 'W001',
            'receipt_id' => 'R001_linked',
            'erp_order' => 'E001_linked',
            'erp_order_type' => 'T001',
            'sf_order_type' => '10',
            'vendor_code' => 'V001',
            'scheduled_receipt_date' => now(),
            'transport_type' => 1,
            'details' => [],
            'inbound_order_id' => 123, // 已关联
        ]);

        // Mock Service (不应该被调用)
        $serviceMock = Mockery::mock(SfInboundOrdersService::class);
        $serviceMock->shouldNotReceive('storeInboundOrder');
        $this->app->instance(SfInboundOrdersService::class, $serviceMock);

        // 执行命令
        $this->artisan('sf:repush-inbound-order', ['ids' => [$sfInboundOrder->id]])
            ->expectsOutput("入库单 ID: {$sfInboundOrder->id} 已经关联了系统入库单 (InboundOrderID: {$sfInboundOrder->inbound_order_id})，请确认是否需要重复推送本次跳过")
            ->assertExitCode(0);
    }

    /**
     * @group SfExpress
     * 测试重新推送命令 - Service 抛出异常
     */
    public function testHandleSkips()
    {
        $user = factory(User::class)->create();
        $sfUser = factory(SfUser::class)->create(['user_id' => 80000]);

        $sfInboundOrder = SfInboundOrder::create([
            'user_id' => 80000,
            'sf_user_id' => $sfUser->id,
            'transaction_id' => 'tx_123456_exception',
            'company_code' => 'C001',
            'warehouse_code' => 'W001',
            'receipt_id' => 'R001_exception',
            'erp_order' => 'E001_exception',
            'erp_order_type' => 'T001',
            'sf_order_type' => '10',
            'vendor_code' => 'V001',
            'scheduled_receipt_date' => now(),
            'transport_type' => 1,
            'details' => [],
            'inbound_order_id' => null,
        ]);

        // Mock Service 抛出异常
        $serviceMock = Mockery::mock(SfInboundOrdersService::class);
        $serviceMock->shouldReceive('storeInboundOrder')
            ->once()
            ->andThrow(new \Exception("Mock Exception Message"));
        
        $this->app->instance(SfInboundOrdersService::class, $serviceMock);

        // 执行命令
        $this->artisan('sf:repush-inbound-order', ['ids' => [$sfInboundOrder->id]])
            ->expectsOutput("入库单 ID: {$sfInboundOrder->id} 推送失败: Mock Exception Message")
            ->assertExitCode(0);
    }
}

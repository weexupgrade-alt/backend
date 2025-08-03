<?php

namespace Tests\Commands\Sys;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;

class PollAndCheckHangUpOrdersTest extends FeatureTestCase
{
    use MockeryPHPUnitIntegration;

    private $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }


    /**
     * 检查卡在中间状态的出库单
     * @return void
     */
    public function testHandleSuccess()
    {
        $orderConfirming = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $orderConfirming->state = OutboundOrder::STATE_CONFIRMING;
        $orderConfirming->updated_at = Carbon::now()->subMinutes(31);
        $orderConfirming->save();

        $orderCharging = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $orderCharging->state = OutboundOrder::STATE_CHARGING;
        $orderCharging->updated_at = Carbon::now()->subMinutes(31);
        $orderCharging->save();

        $this->artisan('sys:poll-and-check-hang-up-orders');

        // 检查 log 文件中是否出现订单号
        $log = file_get_contents(storage_path('logs/debug.log'));
        $this->assertStringContainsString("出库单 [$orderConfirming->orderId] 超过 30 分钟仍未完成“确认”，可能存在异常，请检查。", $log);
        $this->assertStringContainsString("出库单 [$orderCharging->orderId] 超过 30 分钟仍未完成“扣费”，可能存在异常，请检查。", $log);
    }
}

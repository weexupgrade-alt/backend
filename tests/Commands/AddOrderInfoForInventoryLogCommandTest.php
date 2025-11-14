<?php

namespace Commands;

use App\OutboundOrder;
use App\User;
use App\WarehouseInventoryLog;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class AddOrderInfoForInventoryLogCommandTest extends FeatureTestCase
{

    private User $user;

    public function setUp(): void
    {
        parent::setUp();

        // 手动初始化数据库，因为 FeatureTestCase::setUp() 被注释掉了
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        // 执行数据库迁移和播种
        $this->artisan('migrate:fresh', [
            '--env' => 'testing'
        ]);

        $this->seed(\Database\Seeders\TestingSeeder::class);

        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * 测试批量更新出入库日志的 order_id/order_no/order_type 字段
     *
     * @return void
     */
    public function testHandleBatchUpdateInventoryLogs(): void
    {
        // 1. 创建订单
        $order = factory(OutboundOrder::class)->create([
            'order_type' => 'normal',
            'user_id' => $this->user->id,
        ]);


        // 2. 创建出入库日志，remark 带有订单号
        $log = factory(WarehouseInventoryLog::class)->create([
            'remark' => '订单号：' . $order->orderId,
            'order_id' => null,
            'order_no' => null,
            'order_type' => null,
            'created_at' => '2024-10-18 00:00:00',
            'id' => 688327703178809350,
            'change_method' => 'outbound-order',
        ]);


        $this->artisan('add:order-info-for-inventory-log')
            ->assertExitCode(0);

        // 断言日志已被正确更新
        $log->refresh();
        $this->assertEquals($order->id, $log->order_id);
        $this->assertEquals($order->orderId, $log->order_no);
        $this->assertEquals($order->order_type, $log->order_type);
    }
}

// @codingStandardsIgnoreEnd

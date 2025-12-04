<?php

namespace Tests\Unit\Services\Business\Inventory;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Inventory\WarehouseManager;
use App\Services\Global\SysLock\SimpleRoughLock;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class WarehouseManagerTest extends TestCase
{
    /**
     * 转运订单: 系统正在锁定时， 应当无法出库
     *
     * @return void
     */

    public function testTransportOutboundWhenLockedThrowsException()
    {
        $expectedMessage = Helper::trans('exceptions.common.message', [
            'message' => '系统正在对该功能进行锁定中，请稍后再试。'
        ]);

        $lockKey = Helper::REDIS_KEY_PREFIX . 'LOCKS:SimpleRoughLock:' . SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING;

        Redis::shouldReceive('get')
            ->once()
            ->with($lockKey)
            ->andReturn(true);

        $warehouseManager = new WarehouseManager();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($expectedMessage);

        $warehouseManager->transportOutbound(
            123,
            456,
            1,
            'mock-change-method',
            789,
            [],
            null
        );
    }
}

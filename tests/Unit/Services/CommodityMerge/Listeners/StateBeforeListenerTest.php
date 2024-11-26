<?php

namespace CommodityMerge\Listeners;

use App\InboundOrder;
use Tests\Unit\UnitTestCase;

class StateBeforeListenerTest extends UnitTestCase
{
    /**
     * 测试下各种类型的订单在状态变更后能否正确触发事件
     */
    public function testEventStateBefore()
    {
        $userId = 80000;
        $warehouseId = 1;
        // 先创建一个头程订单
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'state' => InboundOrder::STATE_DRAFT,
        ]);
        $this->assertEquals(InboundOrder::STATE_DRAFT, $entry->state);
        // 开始进行状态的变更
        $entry->runEvent('confirm');
    }
}

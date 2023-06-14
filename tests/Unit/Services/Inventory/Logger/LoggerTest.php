<?php

namespace Tests\Unit\Services\Inventory\Logger;

use App\Services\Inventory\Logger\WarehouseOutboundLogBuilder;
use Tests\TestCase;

class LoggerTest extends TestCase
{
    /**
     * saveToOld 方法测试
     * @return void
     */
    public function testSaveToOld()
    {
        $logger = $this->getMockBuilder(WarehouseOutboundLogBuilder::class)
            ->onlyMethods(['getLogData', 'getOldLogData','setLogData'])
            ->getMock();
        $fakeNew = [
            'add_quantity' => 1,
            'deduce_quantity' => 2,
            'before_quantity' => 3,
            'after_quantity' => 4,
            'container_id' => 5,
            'commodity_id' => 5,
            'storage_area' => 6,
            'change_method' => 'bulk-commodity-discard',
            'remark' => 'remark',
            'total_quantity' => 9,
            'warehouse_id' => 1,
            'user_id' => 10
        ];
        $fakeOld = [
            'addQuantity' => 1,
            'deduceQuantity' => 2,
            'beforeQuantity' => 3,
            'afterQuantity' => 4,
            'containerId' => 5,
            'commodityId' => 5,
            'storage_area' => 6,
            'changeMethod' => 'bulk-commodity-discard',
            'remark' => 'remark',
            'total_quantity' => 9,
            'warehouse_id' => 1,
            'user_id' => 10
        ];
        $logger->expects($this->any())->method('getLogData')->willReturn($fakeNew);
        $logger->expects($this->any())->method('getOldLogData')->willReturn($fakeOld);

        $logger->checkAndSaveOld(); // 不会抛出异常， 因为 saveToOld 为 false ，函数随即就返回了；
        $this->expectOutputString('');

        // 断言：由于 saveToOld 置为 false , 则 inventory_log 表没有数据
        $this->assertDatabaseCount('inventory_logs', 0);

    }
}

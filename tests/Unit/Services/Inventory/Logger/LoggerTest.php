<?php

namespace Tests\Unit\Services\Inventory\Logger;

use App\Helper;
use App\InventoryLog;
use App\Services\Inventory\Logger\WarehouseOutboundLogBuilder;
use Tests\TestCase;

class LoggerTest extends TestCase
{

    /**
     * saveToOld 方法测试
     * @return void
     */
    public function testSaveToOld(){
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
        $logger->expects($this->once())->method('getLogData')->willReturn($fakeNew);
        $logger->expects($this->once())->method('getOldLogData')->willReturn($fakeOld);


        $logger->saveToOld(); // 不会抛出异常
        $this->expectOutputString('');

        $logger = $this->getMockBuilder(WarehouseOutboundLogBuilder::class)
            ->onlyMethods(['getLogData', 'getOldLogData','setLogData'])
            ->getMock();
        $fakeOld['remark'] = 'remark2';
        $logger->expects($this->once())->method('getLogData')->willReturn($fakeNew);
        $logger->expects($this->once())->method('getOldLogData')->willReturn($fakeOld);

        $this->expectException(\App\Exceptions\LogicException::class);
        $logger->saveToOld();
    }
}

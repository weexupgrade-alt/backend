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
        $logger->checkAndSaveOld(); // 不会抛出异常
        $this->expectOutputString('');
    }
}

<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\BulkWarehouseEntry;
use Tests\FeatureTestCase;
use App\BulkWarehouseEntryBoxItem;
use App\Services\Charge\Manager\BulkWarehouseEntry\CountingManager;

class BulkCountingManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = ['getCheckCharge'];
        $mock = $this->getMockBuilder(CountingManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试大宗清点费
     */
    public function testGetCheckCharge()
    {
        $testList = [
            ['charge_base' => 0.1, 'currency' => 'USD', 'container_standard' => '20GP', 'count' => 1],
            ['charge_base' => 10, 'currency' => 'USD', 'container_standard' => '40GP', 'count' => 100],
            ['charge_base' => 20, 'currency' => 'USD', 'container_standard' => '40HQ', 'count' => 200],
            ['charge_base' => 50, 'currency' => 'USD', 'container_standard' => '45HQ', 'count' => 500],
            ['charge_base' => 0, 'currency' => 'CAD', 'container_standard' => '20GP', 'count' => 1],
            ['charge_base' => 0, 'currency' => 'CAD', 'container_standard' => '40GP', 'count' => 100],
            ['charge_base' => 0, 'currency' => 'CAD', 'container_standard' => '40HQ', 'count' => 200],
            ['charge_base' => 0, 'currency' => 'CAD', 'container_standard' => '45HQ', 'count' => 500],
        ];
        foreach ($testList as $item) {
            $boxItem = Mockery::mock(BulkWarehouseEntryBoxItem::class)->makePartial();
            $boxItem->count = $item['count'];
            $entry = Mockery::mock(BulkWarehouseEntry::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('items->with->with->whereHas->whereHas->orderBy->get')->andReturn([$boxItem]);
            $manager = new CountingManager($entry);
            $chargeItem = $manager->getCheckCharge();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
        }
    }
}

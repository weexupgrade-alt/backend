<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\InboundOrder;
use App\InboundOrderBox;
use App\ReturnPlanEntryError;
use App\Services\Business\Charge\Manager\ReturnPlanEntryErrorManager;
use Mockery;
use Tests\old\FeatureTestCase;

class ReturnPlanEntryErrorManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试单次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getChangeBarcodeCharge',
            'getDiscardCharge',
            'getTakePhotoCharge',
        ];
        $mock = $this->getMockBuilder(ReturnPlanEntryErrorManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnceParallel();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试周期扣费调用的费用
     */
    public function testChargeItemsPeriodically()
    {
        $methods = [
            'getHandleTimeoutCharge',
        ];
        $mock = $this->getMockBuilder(ReturnPlanEntryErrorManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsPeriodically();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试换标费
     */
    public function testGetChangeBarcodeCharge()
    {
        $testList = [
            // 单价 * count
            ['base' => 0.6, 'currency' => 'USD', 'count' => 1],
            ['base' => 0, 'currency' => 'CAD', 'count' => 100],
            ['base' => 6, 'currency' => 'USD', 'count' => 10],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(ReturnPlanEntryError::class)->makePartial();
            $manager = Mockery::mock(ReturnPlanEntryErrorManager::class)->makePartial();
            $order->shouldReceive('getCurrencyAttribute')->andReturn($item['currency']);
            $order->count = $item['count'];
            $manager->chargeable = $order;
            $charge = $manager->getChangeBarcodeCharge();
            $this->assertEquals($item['base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试弃置费
     */
    public function testGetDiscardCharge()
    {
        $testList = [
            // 单价 * count
            ['base' => 0.1, 'currency' => 'USD', 'count' => 1],
            ['base' => 0, 'currency' => 'CAD', 'count' => 100],
            ['base' => 1, 'currency' => 'USD', 'count' => 10],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(ReturnPlanEntryError::class)->makePartial();
            $manager = Mockery::mock(ReturnPlanEntryErrorManager::class)->makePartial();
            $order->shouldReceive('getCurrencyAttribute')->andReturn($item['currency']);
            $order->count = $item['count'];
            $manager->chargeable = $order;
            $charge = $manager->getDiscardCharge();
            $this->assertEquals($item['base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试拍照费
     */
    public function testGetTakePhotoCharge()
    {
        $testList = [
            // 单价 * 照片数
            ['base' => 1, 'currency' => 'USD', 'count' => 1],
            ['base' => 0, 'currency' => 'CAD', 'count' => 20],
            ['base' => 10, 'currency' => 'USD', 'count' => 10],
            ['base' => 0, 'currency' => 'USD', 'count' => 0],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(ReturnPlanEntryError::class)->makePartial();
            $manager = Mockery::mock(ReturnPlanEntryErrorManager::class)->makePartial();
            $order->shouldReceive('getCurrencyAttribute')->andReturn($item['currency']);
            if ($item['count'] > 0) {
                $order->images = array_fill(0, $item['count'], 'image_url');
                $manager->chargeable = $order;
                $charge = $manager->getTakePhotoCharge();
                $this->assertEquals($item['base'], $charge->price(), "TestData:" . json_encode($item));
            } else {
                $this->assertNull($manager->getTakePhotoCharge(), "TestData:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试延迟处理费
     */
    public function testGetHandleTimeoutCharge()
    {
        $testList = [
            ['base' => 3, 'currency' => 'USD','is_truck' => true],
            ['base' => 0, 'currency' => 'CAD','is_truck' => true],
            ['base' => 0.5, 'currency' => 'USD','is_truck' => false],
            ['base' => 0, 'currency' => 'CAD','is_truck' => false],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(ReturnPlanEntryError::class)->makePartial();
            $manager = Mockery::mock(ReturnPlanEntryErrorManager::class)->makePartial();
            $entryBox = Mockery::mock(InboundOrderBox::class)->makePartial();
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->is_truck = $item['is_truck'];
            $entryBox->entry = $entry;
            $order->entryBox = $entryBox;
            $order->shouldReceive('getCurrencyAttribute')->andReturn($item['currency']);
            $manager->chargeable = $order;
            $charge = $manager->getHandleTimeoutCharge();
            $this->assertEquals($item['base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试延迟处理费 - 没有头程
     */
    public function testGetHandleTimeoutChargeNull()
    {
        $order = Mockery::mock(ReturnPlanEntryError::class)->makePartial();
        $manager = Mockery::mock(ReturnPlanEntryErrorManager::class)->makePartial();
        $entryBox = Mockery::mock(InboundOrderBox::class)->makePartial();
        $order->entryBox = $entryBox;
        $order->shouldReceive('getCurrencyAttribute')->andReturn('USD');
        $manager->chargeable = $order;
        $this->assertNull($manager->getHandleTimeoutCharge());
    }
}

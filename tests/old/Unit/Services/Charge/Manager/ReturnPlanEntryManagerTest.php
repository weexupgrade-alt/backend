<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\Charge\Manager\ReturnPlanEntryManager;
use Mockery;
use Tests\old\FeatureTestCase;

class ReturnPlanEntryManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getInboundFirstCharge',
            'getCategoryCharge',
            'getCheckCharge',
        ];
        $mock = $this->getMockBuilder(ReturnPlanEntryManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnceParallel();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试首次入库费
     */
    public function testGetInboundFirstCharge()
    {
        $testList = [
            ['charge_base' => 0.2, 'currency' => 'USD','items_count' => 1, 'item_count' => 1],
            ['charge_base' => 2, 'currency' => 'USD','items_count' => 2, 'item_count' => 5],
            ['charge_base' => 0, 'currency' => 'CAD','items_count' => 100, 'item_count' => 100],
        ];
        foreach ($testList as $item) {
            $entry = Mockery::mock(ReturnPlanEntry::class)->makePartial();
            $entryItem = Mockery::mock(ReturnPlanEntryBoxItem::class)->makePartial();
            $entryItem->count = $item['item_count'];
            $entry->items = collect(array_fill(0, $item['items_count'], $entryItem));
            $entry->is_inbound_first = true;
            $entry->currency = $item['currency'];
            $manager = new ReturnPlanEntryManager($entry);
            $charge = $manager->getInboundFirstCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试非首次入库费
     */
    public function testGetInboundFirstNullCharge()
    {
        $entry = Mockery::mock(ReturnPlanEntry::class)->makePartial();
        $entryItem = Mockery::mock(ReturnPlanEntryBoxItem::class)->makePartial();
        $entryItem->count = 1;
        $entry->items = collect([$entryItem]);
        $entry->is_inbound_first = false;
        $entry->currency = 'USD';
        $manager = new ReturnPlanEntryManager($entry);
        $this->assertNull($manager->getInboundFirstCharge());
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试检查费
     */
    public function testGetCheckCharge()
    {
        $testList = [
            ['charge_base' => 0.3, 'currency' => 'USD','items_count' => 1, 'item_count' => 1],
            ['charge_base' => 0.3, 'currency' => 'CAD','items_count' => 1, 'item_count' => 1],
            ['charge_base' => 3, 'currency' => 'USD','items_count' => 1, 'item_count' => 10],
            ['charge_base' => 60, 'currency' => 'CAD','items_count' => 2, 'item_count' => 100],
        ];
        foreach ($testList as $item) {
            $entry = Mockery::mock(ReturnPlanEntry::class)->makePartial();
            $entryItem = Mockery::mock(ReturnPlanEntryBoxItem::class)->makePartial();
            $entryItem->count = $item['item_count'];
            $entry->shouldReceive('items->get')->andReturn(array_fill(0, $item['items_count'], $entryItem));
            $entry->currency = $item['currency'];
            $manager = new ReturnPlanEntryManager($entry);
            $charge = $manager->getCheckCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试品类费
     */
    public function testGetCategoryCharge()
    {
        $testList = [
            ['charge_base' => 0, 'currency' => 'USD','boxes_count' => 1, 'sku_count' => 1],
            ['charge_base' => 0, 'currency' => 'CAD','boxes_count' => 1, 'sku_count' => 1],
            ['charge_base' => 0.15, 'currency' => 'USD','boxes_count' => 1, 'sku_count' => 3],
            ['charge_base' => 0.15, 'currency' => 'CAD','boxes_count' => 1, 'sku_count' => 3],
        ];
        foreach ($testList as $item) {
            $entry = Mockery::mock(ReturnPlanEntry::class)->makePartial();
            $box = Mockery::mock(ReturnPlanEntryBox::class)->makePartial();
            $boxItem = Mockery::mock(ReturnPlanEntryBoxItem::class)->makePartial();
            $boxItem->count = $item['sku_count'];
            $boxItem->shouldReceive('orderBy->get')->andReturn(array_fill(0, $item['sku_count'], $boxItem));
            $boxItem->shouldReceive('select->get->pluck->unique->count')->andReturn($item['sku_count']);
            $box->shouldReceive('items')->andReturn($boxItem);
            $entry->boxes = array_fill(0, $item['boxes_count'], $box);
            $entry->currency = $item['currency'];
            $manager = new ReturnPlanEntryManager($entry);
            $charge = $manager->getCategoryCharge();
            // TODO 价格判断取了 ROUND
            $this->assertEquals($item['charge_base'], round($charge->price(), 2), "TestData:" . json_encode($item));
        }
    }
}

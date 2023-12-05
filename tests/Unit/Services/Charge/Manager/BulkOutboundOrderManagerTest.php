<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use Tests\FeatureTestCase;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\ChargeItemWithReduce;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\BulkOutboundOrderManager;

class BulkOutboundOrderManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费 - 超长或超重附加费
     */
    public function testGetBusySeasonChargeLongWeight()
    {
        $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
        $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
        $delivery = Mockery::mock(BulkOutboundOrderDelivery::class)->makePartial();
        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $overLongItem = new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_LONG'), 0);
        $overLongItem->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_LONG'), 1));
        $manager->shouldReceive('getOverLongPrice')->andReturn($overLongItem);
        $overWeightItem = new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_WEIGHT'), 0);
        $overWeightItem->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_WEIGHT'), 1));
        $manager->shouldReceive('getOverWeightPrice')->andReturn($overWeightItem);
        $manager->shouldReceive('getOverLargePrice')->andReturn(
            new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'), 0)
        );
        $delivery->shipping_channel_key = 'FedEx_GRD_LARGE';
        $delivery->current_order = $order;
        $order->deliveries = [$delivery];
        $order->custom_channel = false;
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $busyCharge = $manager->getBusySeasonCharge();
        $this->assertEquals(2.3 * 2, $busyCharge->price());
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费 - 超大附加费
     */
    public function testGetBusySeasonChargeOverLarge()
    {
        $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
        $manager = Mockery::mock(BulkOutboundOrderManager::class)->makePartial();
        $delivery = Mockery::mock(BulkOutboundOrderDelivery::class)->makePartial();
        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $manager->shouldReceive('getOverLongPrice')->andReturn(
            new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_LONG'), 0)
        );
        $manager->shouldReceive('getOverWeightPrice')->andReturn(
            new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_WEIGHT'), 0)
        );
        $overLarge = new ChargeItemWithReduce(ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'), 0);
        $overLarge->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'), 1));
        $overLarge->appendSub(new ChargeItem(ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'), 1));
        $manager->shouldReceive('getOverLargePrice')->andReturn($overLarge);
        $delivery->shipping_channel_key = 'FedEx_GRD_LARGE';
        $delivery->current_order = $order;
        $order->deliveries = [$delivery];
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $busyCharge = $manager->getBusySeasonCharge();
        $this->assertEquals(23.5 * 2, $busyCharge->price());
    }
}

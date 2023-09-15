<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\OutboundOrder;
use Tests\FeatureTestCase;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\OutboundOrderManager;

class OutboundOrderManagerTest extends FeatureTestCase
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
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $order->shipping_channel_key = 'FedEx_GRD';
        $order->actual_weight = 22501;
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $busyCharge = $manager->getBusySeasonCharge();
        $this->assertEquals(4.1, $busyCharge->price());
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费 - 超大附加费
     */
    public function testGetBusySeasonChargeOverLarge()
    {
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $manager->shouldReceive('getOverLargePrice')->andReturn(
            new ChargeItem(
                ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'),
                1
            )
        );
        $order->shipping_channel_key = 'FedEx_GRD';
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $busyCharge = $manager->getBusySeasonCharge();
        $this->assertEquals(47, $busyCharge->price());
    }
}

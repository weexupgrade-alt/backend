<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\DirectOrder;
use Tests\FeatureTestCase;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\DirectOrderManager;

class DirectOrderManagerTest extends FeatureTestCase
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
        $directOrder = Mockery::mock(DirectOrder::class)->makePartial();
        $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $directOrder->shipping_channel_key = 'FedEx_GRD';
        $directOrder->actual_weight = 22501;
        $manager->chargeable = $directOrder;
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
        $directOrder = Mockery::mock(DirectOrder::class)->makePartial();
        $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $manager->shouldReceive('getOverLargePrice')->andReturn(
            new ChargeItem(
                ChargeManager::getChargeName('CHARGE_NAME_OVER_LARGE'),
                1
            )
        );
        $directOrder->shipping_channel_key = 'FedEx_GRD';
        $manager->chargeable = $directOrder;
        $busyCharge = $manager->getBusySeasonCharge();
        $this->assertEquals(47, $busyCharge->price());
    }
}

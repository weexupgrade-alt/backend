<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\User;
use App\OrderAddress;
use App\OutboundOrder;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\OutboundOrderManager;

class OutboundOrderManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试Fedex_GRD运费
     */
    public function testGetShippingChargeFedexGrd()
    {
        $address = Mockery::mock(OrderAddress::class)->makePartial();
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $order->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $address->shouldReceive('getMutatedAttributes')->andReturn([]);
        $address->postal_code = '005'; // zone 5
        $order->user = $this->user;
        $order->shipTo = $address;
        $order->shipping_channel_key = 'FedEx_GRD';
        $order->actual_weight = 1360; // 1350-1800)
        $order->warehouse_id = 1;
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $charge = $manager->getShippingCharge();
        $this->assertEquals(14.75, $charge->price());
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试Fedex_GRD运费
     */
    public function testGetShippingChargeFedexGrdLarge()
    {
        $address = Mockery::mock(OrderAddress::class)->makePartial();
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $order->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $address->shouldReceive('getMutatedAttributes')->andReturn([]);
        $address->postal_code = '005'; // zone 5
        $order->user = $this->user;
        $order->shipTo = $address;
        $order->shipping_channel_key = 'FedEx_GRD_LARGE';
        $order->actual_weight = 8110; // 8100-8550)
        $order->warehouse_id = 1;
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $charge = $manager->getShippingCharge();
        $this->assertEquals(15.09, $charge->price());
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
        $this->assertEquals(8.2, $busyCharge->price());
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
        $this->assertEquals(86, $busyCharge->price());
    }

    /**
     * 测试Zipto Hd Ltl 渠道燃油附加费
     * @test
     * @group Unit/Services/Charge/Manager/ZiptoHdLtlFuleCharge
     */
    public function testZiptoHdLtlFuleCharge()
    {
        $address = Mockery::mock(OrderAddress::class)->makePartial();
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $order->shouldReceive('getShippingChargeDiscount')->andReturn(0.5);

        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
//        $manager->shouldReceive('isBusySeason')->andReturn(true);
        $order->shipping_channel_key = 'ZIPTO_HD_LTL';
        $address->shouldReceive('getMutatedAttributes')->andReturn([]);
        $address->postal_code = '10001';
        $order->user = $this->user;
        $order->shipTo = $address;
        $order->actual_weight = 1360;
        $order->warehouse_id = 1;
//        $order->actual_weight = 22501;
        $order->currency = 'USD';

        $manager->chargeable = $order;
        // 获取燃油附加费
        $fuleCharge = $manager->getFuelCharge();
        // 运费
        $shippingCharge = $manager->getShippingCharge()->price() ?? 0;
        // 服务费
        $serviceCharge = $manager->getServiceCharge()->price() ?? 0;
        // 偏远地址附加费
        $remotePrice = $manager->getRemotePrice()->price() ?? 0;
        // 加州地区附加费
        $calsurPrice = $manager->getCalsurCharge()->price() ?? 0;
        // 获取燃油附加费 费率
        $fuleRate = $order->getFuleRate();

        // 手动计算
        $money = ($shippingCharge + $serviceCharge + $remotePrice + $calsurPrice) * $fuleRate;
        $money = round($money, 2);
        // 比对金额
        $this->assertEquals($fuleCharge->price(), $money);

        // -----------------------------------------------
        // 换一个渠道来测试下 燃油附加费，看下正常的公式是否正确
        // -----------------------------------------------

        $address = Mockery::mock(OrderAddress::class)->makePartial();
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $order->shouldReceive('getShippingChargeDiscount')->andReturn(0.5);

        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $order->shipping_channel_key = 'USPS_PM';
        $address->shouldReceive('getMutatedAttributes')->andReturn([]);
        $address->postal_code = '10001';
        $order->user = $this->user;
        $order->shipTo = $address;
        $order->actual_weight = 1360;
        $order->warehouse_id = 1;
        $order->currency = 'USD';

        $manager->chargeable = $order;
        // 获取燃油附加费
        $fuleCharge = $manager->getFuelCharge();
        // 运费
        $shippingCharge = $manager->getShippingCharge()->price() ?? 0;
        // 获取燃油附加费 费率
        $fuleRate = $order->getFuleRate();

        // 手动计算
        $money = $shippingCharge * $fuleRate;
        $money = round($money, 2);
        // 比对金额
        $this->assertEquals($fuleCharge->price(), $money);
    }
}

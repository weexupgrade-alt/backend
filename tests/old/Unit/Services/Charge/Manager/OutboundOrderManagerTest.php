<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Helper;
use App\OrderAddress;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\Business\Charge\Manager\OutboundOrderManager;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\old\FeatureTestCase;

class OutboundOrderManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }
    // @codingStandardsIgnoreStart
    /**
     * 获取TestData
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/OutboundOrder.csv'; // 旺季时用这个
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取渠道运费
     */
    public function testGetShippingCharge()
    {
        // 调用 OutboundOrder 的 rawShippingCharge 方法
        foreach ($this->getChargeTestData('CHARGE_NAME_SHIPPING') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $order->shouldReceive('getShippingChargeDiscount')->andReturn($item['discount']);
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getShippingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试签收费
     */
    public function testGetSigconCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_SIGCON') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $order->shouldReceive('isSigcon')->andReturn(true);
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getSigconCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试处理费
     */
    public function testGetHandleCharge()
    {
        // 2026年1月1日之前沿用历史处理费
        Carbon::setTestNow('2025-12-31');

        $filePath = 'tests/old/files/ChargeManager/OutboundOrderNotBusy_old.csv';
        $data = Helper::readCsv($filePath);
        $chargeItems = collect($data)->where('name', 'CHARGE_NAME_HANDLE')->toArray();
        foreach ($chargeItems as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']);
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }

        Carbon::setTestNow('2026-01-01');

        foreach ($this->getChargeTestData('CHARGE_NAME_HANDLE') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']);
            $order->shouldReceive('countItems')->andReturn($item['items_count']);
            $material->weight = $item['material_weight'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
        Carbon::setTestNow();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试打包费
     */
    public function testGetPackingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_PACKING') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $order->shouldReceive('getPackageChargeDiscount')->andReturn($item['discount']);
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getPackingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试服务费
     */
    public function testGetServiceCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_SERVICE') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            // 根据订单包裹边长多收取服务费
            $order->actual_length = $item['length'];
            $order->actual_width = $item['width'];
            $order->actual_height = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getServiceCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试服务费 - 最长边大于等于设置的长，多收服务费
     */
    public function testGetServiceChargeLongestSide()
    {
        $testList = [
            ['charge_base' => 100, 'max_length' => 244, 'channel_key' => 'ZIPTO_HD_LTL','currency' => 'USD' ,'warehouse_id' => 1],
            ['charge_base' => 150, 'max_length' => 305, 'channel_key' => 'ZIPTO_HD_LTL','currency' => 'USD' ,'warehouse_id' => 1],
            ['charge_base' => 200, 'max_length' => 488, 'channel_key' => 'ZIPTO_HD_LTL','currency' => 'USD' ,'warehouse_id' => 1],
            ['charge_base' => 350, 'max_length' => 610, 'channel_key' => 'ZIPTO_HD_LTL','currency' => 'USD' ,'warehouse_id' => 1],
        ];
        foreach ($testList as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_length = $item['max_length'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getServiceCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试燃油附加费
     */
    public function testGetFuelCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_FUEL') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->order_type = OutboundOrder::TYPE_OUTBOUND_ORDER;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $channel = $order->getShippingChannel();
            $order->shouldReceive('getShippingPrice')->andReturn([
                'shipping_price' => 100,// 设置运费为 100
                'channel' => $channel
            ]);
            $manager->chargeable = $order;
            $charge = $manager->getFuelCharge();
            if ($item['charge_base'] == 0) {
                $this->assertNull($charge, "TestData:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试住宅地址附加费
     */
    public function testGetResidentialExtraPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_RESIDENCE') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address->is_residence = 1;
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->shouldReceive('isResidentialExtraTime')->andReturn(true);
            $manager->chargeable = $order;
            $charge = $manager->getResidentialExtraPrice();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试住宅地址附加费 - 不在住宅旺季附加费收费时间段内
     */
    public function testGetResidentialExtraPriceNotResidenceExtraTimeNull()
    {
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $manager->shouldReceive('isResidentialExtraTime')->andReturn(false);
        $this->assertNull($manager->getResidentialExtraPrice());
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试住宅地址附加费 - 不是住宅地址
     */
    public function testGetResidentialExtraPriceNotResidenceNull()
    {
        $address = Mockery::mock(OrderAddress::class)->makePartial();
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $manager->shouldReceive('isResidentialExtraTime')->andReturn(true);
        $address->is_residence = 0;
        $order->shipTo = $address;
        $manager->chargeable = $order;
        $this->assertNull($manager->getResidentialExtraPrice());
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试住宅地址附加费 - 非 UPS 或 Fedex 抛错
     */
    public function testGetResidentialExtraPriceException()
    {
        $address = Mockery::mock(OrderAddress::class)->makePartial();
        $order = Mockery::mock(OutboundOrder::class)->makePartial();
        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
        $address->is_residence = 1;
        $order->user = $this->user;
        $order->shipTo = $address;
        $order->shipping_channel_key = 'DHL_EC_EXP';
        $manager->shouldReceive('isResidentialExtraTime')->andReturn(true);
        $manager->chargeable = $order;
        $this->expectExceptionMessage('住宅地址附加费：该渠道不支持 - DHL_EC_EXP');
        $manager->getResidentialExtraPrice();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试偏远附加费
     */
    public function testGetRemotePrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_ADDRESS_REMOTE') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $address->postal_code = $item['postal_code'];
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $order->shipTo = $address;
            $manager->chargeable = $order;
            $charge = $manager->getRemotePrice();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试超长附加费
     */
    public function testGetOverLongPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LONG') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actual_length = $item['length'];
            $order->actual_width = $item['width'];
            $order->actual_height = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getOverLongPrice();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试超重附加费
     */
    public function testGetOverWeightPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_WEIGHT') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actual_length = $item['length'];
            $order->actual_width = $item['width'];
            $order->actual_height = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getOverWeightPrice();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试超大件附加费
     */
    public function testGetOverLargePrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LARGE') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->shipTo = $address;
            $order->shouldReceive('getTotalVolumeAttribute')->andReturn($item['length'] * $item['width'] * $item['height']);
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actual_length = $item['length'];
            $order->actual_width = $item['width'];
            $order->actual_height = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getOverLargePrice();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费
     */
    public function testGetBusySeasonCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_BUSY_SEASON') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actual_length = $item['length'];
            $order->actual_width = $item['width'];
            $order->actual_height = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            if(!empty($item['date_time'])){
                Carbon::setTestNow(Carbon::parse($item['date_time']));
            }
            $busyCharge = $manager->getBusySeasonCharge();
            if ($item['charge_base'] == 0) {
                $this->assertNull($busyCharge, "TestData:" . json_encode($item));
            } else {
                $this->assertNotNull($busyCharge, "TestData:" . json_encode($item));
                $this->assertEquals($item['charge_base'], $busyCharge->price(), "TestData:" . json_encode($item));
            }
            // 重置测试时间
            Carbon::setTestNow();
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试加州地区附加费
     */
    public function testGetCalsurCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_CALSUR') as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $address->state = $item['state'];
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getCalsurCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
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

        // @deprecated USPS_PM 渠道已经禁用，其api 走 kcl_usps ，最终会走到 Kaicangle\ZiptoUSPS::class 类，已废弃。
        // 可查看：config/shipping/api.php 历史记录
//        $address = Mockery::mock(OrderAddress::class)->makePartial();
//        $order = Mockery::mock(OutboundOrder::class)->makePartial();
//        $order->shouldReceive('getShippingChargeDiscount')->andReturn(0.5);
//
//        $manager = Mockery::mock(OutboundOrderManager::class)->makePartial();
//        $order->shipping_channel_key = 'USPS_PM';
//        $address->shouldReceive('getMutatedAttributes')->andReturn([]);
//        $address->postal_code = '10001';
//        $order->user = $this->user;
//        $order->shipTo = $address;
//        $order->actual_weight = 1360;
//        $order->warehouse_id = 1;
//        $order->currency = 'USD';
//
//        $manager->chargeable = $order;
//        // 获取燃油附加费
//        $fuleCharge = $manager->getFuelCharge();
//        // 运费
//        $shippingCharge = $manager->getShippingCharge()->price() ?? 0;
//        // 获取燃油附加费 费率
//        $fuleRate = $order->getFuleRate();
//
//        // 手动计算
//        $money = $shippingCharge * $fuleRate;
//        $money = round($money, 2);
//        // 比对金额
//        $this->assertEquals($fuleCharge->price(), $money);
    }
}

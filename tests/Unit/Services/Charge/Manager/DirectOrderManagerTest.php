<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\User;
use App\Helper;
use App\DirectOrder;
use App\OrderAddress;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use App\Services\Charge\Manager\DirectOrderManager;

class DirectOrderManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }
    /**
     * 获取测试数据
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/DirectOrder.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getShippingCharge',
            'getSigconCharge',
            'getHandleCharge',
            'getPackingCharge',
            'getServiceCharge',
            'getFuelCharge',
            'getRemotePrice',
            'getOverLongPrice',
            'getOverWeightPrice',
            'getOverLargePrice',
            'getBusySeasonCharge',
        ];
        $mock = $this->getMockBuilder(DirectOrderManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取渠道运费
     */
    public function testGetShippingCharge()
    {
        // 调用 DirectOrder 的 getShippingPrice 方法
        // 与 OutboundOrder 主要是 ZIPTO_HD_LTL 渠道有区别
        foreach ($this->getChargeTestData('CHARGE_NAME_SHIPPING') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $order->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $order->shouldReceive('getDirectOrderShippingChargeDiscount')->andReturn($item['discount']);
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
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
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试签收费
     */
    public function testGetSigconCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_SIGCON') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $order->shouldReceive('isSigcon')->andReturn(true);
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getSigconCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试处理费
     */
    public function testGetHandleCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_HANDLE') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $order->shouldReceive('getDirectOrderProcessingChargeDiscount')->andReturn($item['discount']);
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试打包费
     */
    public function testGetPackingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_PACKING') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $order->shouldReceive('getDirectOrderPackageChargeDiscount')->andReturn($item['discount']);
            $order->package_id = 1;
            $order->packing_charge = 1;
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getPackingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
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
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $order->shouldReceive('getShippingPrice')->andReturn(100); // 设置运费为 100
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $order->user = $this->user;
            $order->shipTo = $address;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getServiceCharge();
            if ($item['charge_base'] == 0) {
                $this->assertNull($charge, "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试燃油附加费
     */
    public function testGetFuelCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_FUEL') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $order->shouldReceive('getShippingPrice')->andReturn(100); // 设置运费为 100
            $manager->chargeable = $order;
            $charge = $manager->getFuelCharge();
            if ($item['charge_base'] == 0) {
                $this->assertNull($charge, "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试偏远附加费
     */
    public function testGetRemotePrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_ADDRESS_REMOTE') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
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
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试超长附加费
     */
    public function testGetOverLongPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LONG') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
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
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试超重附加费
     */
    public function testGetOverWeightPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_WEIGHT') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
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
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试超大件附加费
     */
    public function testGetOverLargePrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LARGE') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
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
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试旺季附加费
     */
    public function testGetBusySeasonCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_BUSY_SEASON') as $item) {
            $order = Mockery::mock(DirectOrder::class)->makePartial();
            $manager = Mockery::mock(DirectOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $manager->shouldReceive('isBusySeason')->andReturn(true);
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
            $busyCharge = $manager->getBusySeasonCharge();
            if (!is_null($busyCharge)) {
                $this->assertEquals($item['charge_base'], $busyCharge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
}

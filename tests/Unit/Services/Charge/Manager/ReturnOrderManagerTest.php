<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use App\OrderAddress;
use Mockery;
use App\ReturnOrder;
use Tests\FeatureTestCase;
use App\Services\Charge\Manager\ReturnOrderManager;
use App\Setting;
use App\ShippingChannel;
use App\User;
use Database\Seeders\TestingSeeder;

class ReturnOrderManagerTest extends FeatureTestCase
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
        $filePath = 'tests/files/ChargeManager/ReturnOrder.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试单次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getShippingCharge',
            'getFuelCharge',
            'getHandleCharge',
            'getOverLongPrice',
            'getOverWeightPrice',
            'getOverLargePrice',
            'getBusySeasonCharge',
        ];
        $mock = $this->getMockBuilder(ReturnOrderManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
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
        foreach ($this->getChargeTestData('CHARGE_NAME_SHIPPING') as $item) {
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            // 后续逻辑中的 Class 判断有误，MOCK 的 Class 不是原 ReturnOrder::class
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            // 重新创建 ShippingChannel
            $shippingChannel = Mockery::mock(ShippingChannel::class)->makePartial();
            $channelsConfig = config('shipping.channels');
            $key = $item['channel_key'];
            $this->setPrivateValue($shippingChannel, 'attributes', collect($channelsConfig[$key])->toArray());
            $shippingChannel->shouldReceive('getRemoteExtraPrice')->andReturn(0); // 退件单不收取偏远地区附加费

            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $order->shouldReceive('shipToAddress')->andReturn($address); // 退件单原本获取shipFromAddress
            $order->shouldReceive('getShippingChannel')->andReturn($shippingChannel);
            $order->shouldReceive('getShippingChargeDiscount')->andReturn($item['discount']);
            $order->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actualWeight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getShippingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试燃油附加费
     */
    public function testGetFuelCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_FUEL') as $item) {
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            $order->user = $this->user;
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $order->shouldReceive('getShippingPrice')->andReturn(100);// 设置运费为 100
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
     * 测试超长附加费
     */
    public function testGetOverLongPrice()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_OVER_LONG') as $item) {
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            // 后续逻辑中的 Class 判断有误，MOCK 的 Class 不是原 ReturnOrder::class
            $order->shouldReceive('shipToAddress')->andReturn($address); // 退件单原本获取shipFromAddress
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actualLength = $item['length'];
            $order->actualWidth = $item['width'];
            $order->actualHeight = $item['height'];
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
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            // 后续逻辑中的 Class 判断有误，MOCK 的 Class 不是原 ReturnOrder::class
            $order->shouldReceive('shipToAddress')->andReturn($address); // 退件单原本获取shipFromAddress
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actualLength = $item['length'];
            $order->actualWidth = $item['width'];
            $order->actualHeight = $item['height'];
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
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            // 后续逻辑中的 Class 判断有误，MOCK 的 Class 不是原 ReturnOrder::class
            $order->shouldReceive('shipToAddress')->andReturn($address); // 退件单原本获取shipFromAddress
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actualLength = $item['length'];
            $order->actualWidth = $item['width'];
            $order->actualHeight = $item['height'];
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
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            $manager->shouldReceive('isBusySeason')->andReturn(true);
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            // 后续逻辑中的 Class 判断有误，MOCK 的 Class 不是原 ReturnOrder::class
            $order->shouldReceive('shipToAddress')->andReturn($address); // 退件单原本获取shipFromAddress
            $order->shipping_channel_key = $item['channel_key'];
            $order->actual_weight = $item['weight'];
            $order->actualLength = $item['length'];
            $order->actualWidth = $item['width'];
            $order->actualHeight = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $busyCharge = $manager->getBusySeasonCharge();
            if (!is_null($busyCharge)) {
                $this->assertEquals($item['charge_base'], $busyCharge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试处理费
     */
    public function testGetHandleCharge()
    {
        $order = Mockery::mock(ReturnOrder::class)->makePartial();
        $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
        $order->source = ReturnOrder::SOURCE_ALI;
        // ali user
        $order->user_id = 82528;
        $manager->chargeable = $order;
        $charge = $manager->getHandleCharge();
        $this->assertEquals(2, $charge->price());
    }
}

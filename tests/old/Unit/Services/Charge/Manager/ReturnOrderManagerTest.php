<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\ChannelsConfig;
use App\Commodity;
use App\Helper;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Services\Business\Charge\Manager\ReturnOrderManager;
use App\Services\Business\ShippingChannels\Factories\ShippingChannelFactory;
use App\Services\Internal\Notify\Feishu;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\old\FeatureTestCase;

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
     * 获取TestData
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/ReturnOrder.csv'; // 旺季用这个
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
        $mock->chargeItemsAtOnceParallel();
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
            // 重新创建 ShippingChannel 20250522 从数据库获取渠道
            $channelsConfig = ChannelsConfig::query()->get();
            $channelsConfig = collect($channelsConfig)->keyBy('key')->toArray();
            $key = $item['channel_key'];
            $shippingChannel = ShippingChannelFactory::create($key);
            $shippingChannel->applyConfig($channelsConfig[$key]);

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
            // @codingStandardsIgnoreLine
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
                // @codingStandardsIgnoreLine
                $this->assertNull($charge, "TestData:" . json_encode($item));
            } else {
                // @codingStandardsIgnoreLine
                $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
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
            // @codingStandardsIgnoreLine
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
            // @codingStandardsIgnoreLine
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
            // @codingStandardsIgnoreLine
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
            $order = Mockery::mock(ReturnOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
            $address = Mockery::mock(OrderAddress::class)->makePartial();
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            $address->postal_code = $item['postal_code'];
            $address->country = $item['country'];
            $address->shouldReceive('getMutatedAttributes')->andReturn([]);
            // 后续逻辑中的 Class 判断有误，MOCK 的 Class 不是原 ReturnOrder::class
            $order->shouldReceive('shipToAddress')->andReturn($address); // 退件单原本获取shipFromAddress
            $order->shipping_channel_key = $item['channel_key'];
            $order->actualWeight = $item['weight'];
            $order->actual_weight = $item['weight'];
            $order->actualLength = $item['length'];
            $order->actualWidth = $item['width'];
            $order->actualHeight = $item['height'];
            $order->warehouse_id = $item['warehouse_id'];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            if (!empty($item['date_time'])) {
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
     * 测试费用为零
     */
    public function testTotalPriceIsZero()
    {
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
        $order = Mockery::mock(ReturnOrder::class)->makePartial();
        $manager = Mockery::mock(ReturnOrderManager::class)->makePartial();
        $order->user = $this->user;
        $order->shipping_channel_key = 'PAC_SS';
        $order->actual_weight = 100;
        $order->warehouse_id = 1;
        $order->currency = 'USD';
        $manager->chargeable = $order;
        $isZeroPermitted = $manager->isZeroPermitted();
        // PAC_SS 允许为零
        $this->assertEquals(true, $isZeroPermitted);
        $notifyResult = $manager->notifyForZeroOrNegativePrice(0);
        // 推送通知等级为 info
        $this->assertEquals(Feishu::LEVEL_INFO, $notifyResult['level']);
        // 负数时推送等级为 critical
        $notifyResult = $manager->notifyForZeroOrNegativePrice(-1);
        $this->assertEquals(Feishu::LEVEL_CRITICAL, $notifyResult['level']);
        // 非 PAC_SS 渠道不允许为零
        $order->shipping_channel_key = 'USPS_PM';
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);

        $manager->setChargeTerm(ReturnOrderManager::CHARGE_TERM_MUTIPLE);
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(true, $isZeroPermitted);
    }

    /**
     * 订单在确认时就应当扣费
     *
     * @return void
     */
    public function testChargeOrderAtConfirm()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'weight' => 100,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);

        $order = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'ZIPTO_HD_LTL', //刻意这样设置，因为会走 void 的 api ，confirm 时 getLabel 方法才不会报错
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class,
            'city' => 'New York',
            'state' => 'NY',
            'country' => 'US',
            'postal_code' => '10011',
        ]);

        $order->runEvent('confirm');
        $order->refresh();
        $this->assertNotNull($order->price_table);
    }
}

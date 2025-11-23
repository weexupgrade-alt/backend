<?php

namespace Tests\old\Unit\Services\ShippingOrder;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class OutboundTest extends \Tests\old\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });
    }

    /**
     * @group test-channel-money
     * @return void
     */
    public function testChannelOrderUpsCad()
    {
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        // 绑定仓库渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'UPS_CAD_GRD'
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'POST_CAD'
        ]);

        $user = factory(User::class)->create([
            'email_verify' => 1,
            'confirmed_clause' => true,
            'can_use_bulk_service' => true,
            'can_use_direct_order' => true,
            'can_use_return_plan' => true,
            'can_use_check_repair' => true,
            'can_use_truck_service' => true,
            'default_warehouse' => $warehouse->id,
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'category_id' => 201,
            "declareChineseName" => "测试商品一",
            "declareEnglishName" => "test produc 1",
            "declareValue" => "1000",
            "weight" => "80",
            "length" => "121",
            "width" => "15",
            "height" => "8",
            "image" => ""
        ]);

        $postData = [
            "consigneeAddress" => [
                "country" => "CA",
                "contact_name" => "张三",
                "state" => "IL",
                "city" => "Chicago",
                "street1" => "地址一",
                "street2" => "地址二",
                "street3" => "地址三",
                "postal_code" => 'A0K1N0',
                "phone" => "13333335566"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'UPS_CAD_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        // --------------- 测试 UPS 相关
        $response = $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData);
        if ($response->status() !== 200) {
            print_r($response->content());
        }

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        // 匹配价格分区表
        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone('A0K1N0', 'CA', $warehouse->id);
        $this->assertEquals(211, $zone);

        // 匹配偏远地区表
        $remoteExtraPrice = $channel->getRemoteExtraPrice($outbound);
        $this->assertEquals(40, $remoteExtraPrice);

        // 匹配基础价格
        $shippingPrice = $channel->getShippingPrice($outbound);
        $this->assertEquals(26.93, $shippingPrice);

        // 测试附加费用，超长附加费
        $extraCharge = $channel->getExtraPrice($outbound, true);
        $this->assertEquals('20', $extraCharge['over_long_price']);
        $this->assertEquals('0', $extraCharge['over_weight_price']);
        $this->assertEquals('0', $extraCharge['over_large_price']);

        // 测试附加费用，超重附加费
        $commodity->update([
            "weight" => "23050",
            "length" => "121",
            "width" => "15",
            "height" => "8",
        ]);
        $postData['items'] = [
            [
                "count" => 1,
                "key" => $commodity->id
            ]
        ];
        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertOk();

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $channel = $outbound->getShippingChannel();

        $extraCharge = $channel->getExtraPrice($outbound, true);
        $this->assertEquals('0', $extraCharge['over_long_price']);
        $this->assertEquals('22', $extraCharge['over_weight_price']);
        $this->assertEquals('0', $extraCharge['over_large_price']);

        // 测试附加费，超大件附加费
        $commodity->update([
            'weight' => '20',
            'length' => '245',
            'width' => '15',
            'height' => '8',
        ]);
        $postData['items'] = [
            [
                "count" => 1,
                "key" => $commodity->id
            ]
        ];
        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertOk();
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $channel = $outbound->getShippingChannel();

        $extraCharge = $channel->getExtraPrice($outbound, true);
        $this->assertEquals('0', $extraCharge['over_long_price']);
        $this->assertEquals('0', $extraCharge['over_weight_price']);
        $this->assertEquals('125', $extraCharge['over_large_price']);

        // 测试附加费，超大件附加费 换一种边界条件
        $commodity->update([
            'weight' => '20',
            'length' => '80',
            'width' => '70',
            'height' => '60',
        ]);
        $postData['items'] = [
            [
                "count" => 1,
                "key" => $commodity->id
            ]
        ];
        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertOk();
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $channel = $outbound->getShippingChannel();

        $extraCharge = $channel->getExtraPrice($outbound, true);
        $this->assertEquals('0', $extraCharge['over_long_price']);
        $this->assertEquals('0', $extraCharge['over_weight_price']);
        $this->assertEquals('125', $extraCharge['over_large_price']);

        // -------------- 测试 POST 渠道相关

        // 首先测试不同价格分区的渠道 h5
        $postData['shipping_channel_key'] = 'POST_CAD';
        $commodity->update([
            'weight' => '20',
            'length' => '60',
            'width' => '50',
            'height' => '49',
        ]);
        $postData['items'] = [
            [
                "count" => 1,
                "key" => $commodity->id
            ]
        ];

        $postal_code = 'A0AA0K';
        $postData['consigneeAddress']['postal_code'] = $postal_code;
        $this->signIn($user)->postJson(
            \route('home.outbound-orders.store'),
            $postData
        );
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone($postal_code, 'CA', $warehouse->id);
        $this->assertEquals('h5', $zone);

        // f4
        $postal_code = 'B0CB0W';
        $postData['consigneeAddress']['postal_code'] = $postal_code;
        $this->signIn($user)->postJson(
            \route('home.outbound-orders.store'),
            $postData
        );
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone($postal_code, 'CA', $warehouse->id);
        $this->assertEquals('f4', $zone);

        //d2
        $postal_code = 'K0NK2R';
        $postData['consigneeAddress']['postal_code'] = $postal_code;
        $this->signIn($user)->postJson(
            \route('home.outbound-orders.store'),
            $postData
        );
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone($postal_code, 'CA', $warehouse->id);
        $this->assertEquals('d2', $zone);

        //a2
        $postal_code = 'L2AL3K';
        $postData['consigneeAddress']['postal_code'] = $postal_code;
        $this->signIn($user)->postJson(
            \route('home.outbound-orders.store'),
            $postData
        );
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone($postal_code, 'CA', $warehouse->id);
        $this->assertEquals('a2', $zone);

        // 测试超长附加费， 先测试个达不到条件的
        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertOk();
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $channel = $outbound->getShippingChannel();

        $extraCharge = $channel->getExtraPrice($outbound, true);
        $this->assertEquals('0', $extraCharge['over_long_price']);
        $this->assertEquals('0', $extraCharge['over_weight_price']);
        $this->assertEquals('0', $extraCharge['over_large_price']);

        // 测试超长附加费
        $commodity->update([
            'weight' => '20',
            'length' => '101',
            'width' => '30',
            'height' => '30',
        ]);
        $postData['items'] = [
            [
                "count" => 1,
                "key" => $commodity->id
            ]
        ];
        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertOk();
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $channel = $outbound->getShippingChannel();

        $extraCharge = $channel->getExtraPrice($outbound, true);
        $this->assertEquals('28', $extraCharge['over_long_price']);
        $this->assertEquals('0', $extraCharge['over_weight_price']);
        $this->assertEquals('0', $extraCharge['over_large_price']);
    }

    /**
     * @group test-channel-money
     * @return void
     */
    public function testGetCurrencyDataMethod()
    {
        $params = [
            Warehouse::CURRENCY_USD => 1,
            Warehouse::CURRENCY_CAD => 2,
        ];
        // 根据币种来拿
        $data = Helper::getCurrencyData($params, Warehouse::CURRENCY_USD);
        $this->assertEquals(1, $data);

        $data = Helper::getCurrencyData($params, Warehouse::CURRENCY_CAD);
        $this->assertEquals(2, $data);

        // 根据仓库来拿
        $warehouseUsd = factory(Warehouse::class)->create([
           'currency' => Warehouse::CURRENCY_USD,
        ]);

        $warehouseCad = factory(Warehouse::class)->create([
           'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $data = Helper::getCurrencyData($params, null, $warehouseUsd->id);
        $this->assertEquals(1, $data);

        $data = Helper::getCurrencyData($params, null, $warehouseCad->id);
        $this->assertEquals(2, $data);

        // 测试忘记传递币种和仓库参数，报错的情况
        $this->expectException(LogicException::class);
        Helper::getCurrencyData($params);
    }
}
// @codingStandardsIgnoreEnd

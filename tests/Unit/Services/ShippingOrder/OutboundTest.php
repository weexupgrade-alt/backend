<?php

namespace ShippingOrder;

use App\Commodity;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class OutboundTest extends \Tests\TestCase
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
     * @return void
     */
    private function channelOrder()
    {
        $user = User::query()->first();
        $postal_code = 'A0K1N0';//0A1

        $warehouse = factory(Warehouse::class)->create([
            'id' => 9,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
        ]);

        $this->signIn($user)->postJson(
            \route('home.outbound-orders.store'),
            [
                "consigneeAddress" => [
                    "country" => "CA",
                    "contact_name" => "张三",
                    "state" => "IL",
                    "city" => "Chicago",
                    "street1" => "地址一",
                    "street2" => "地址二",
                    "street3" => "地址三",
                    "postal_code" => $postal_code,
                    "phone" => "13333335566"
                ],
                "warehouse_id" => $warehouse->id,
                "shipping_channel_key" => 'UPS_CAD_GRD',
                "ref_no" => "234234",
                "shop_name" => "测试店铺",
                "remark" => "出库单备注",
                "is_package" => true,
                "is_sigcon" => true,
                "items" => [
                    [
                        "count" => 6,
                        "key" => $commodity->id
                    ]
                ],
                "orderType" => "outbound_order"
            ]
        );

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        // 匹配价格分区表
        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone($postal_code, 'CA', '9');
        $this->assertEquals(211, $zone);

        // 匹配偏远地区表
        $remoteExtraPrice = $channel->getRemoteExtraPrice($outbound);
        $this->assertEquals(40, $remoteExtraPrice);

        $postal_code = 'B1T';
        $this->signIn($user)->postJson(
            \route('home.outbound-orders.store'),
            [
                "consigneeAddress" => [
                    "country" => "CA",
                    "contact_name" => "张三",
                    "state" => "IL",
                    "city" => "Chicago",
                    "street1" => "地址一",
                    "street2" => "地址二",
                    "street3" => "地址三",
                    "postal_code" => $postal_code,
                    "phone" => "13333335566"
                ],
                "warehouse_id" => $warehouse->id,
                "shipping_channel_key" => 'POST_CAD',
                "ref_no" => "234234",
                "shop_name" => "测试店铺",
                "remark" => "出库单备注",
                "is_package" => true,
                "is_sigcon" => true,
                "items" => [
                    [
                        "count" => 6,
                        "key" => $commodity->id
                    ]
                ],
                "orderType" => "outbound_order"
            ]
        );

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $channel = $outbound->getShippingChannel();
        $zone = $channel->getShippingZone($postal_code, 'CA', '9');
        $this->assertEquals('f2', $zone);
    }
}

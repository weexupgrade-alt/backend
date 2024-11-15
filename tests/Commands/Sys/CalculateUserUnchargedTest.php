<?php

namespace Sys;

use App\Commodity;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class CalculateUserUnchargedTest extends \Tests\TestCase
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
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试渠道费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '测试SIGCON费用',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '测试处理费用',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '测试包材费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '测试服务费用',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '测试燃油费用',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '测试便宜地区附加费用',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ]
            ]);
        });
    }

    /**
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testCalculateUserUncharged()
    {
        // 加元整理仓库
        $warehouse = Warehouse::query()->find(9);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 9,
                'currency' => Warehouse::CURRENCY_CAD,
            ]);
        }
        $warehouse->currency = Warehouse::CURRENCY_CAD;
        $warehouse->save();
        // 绑定仓储渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'UPS_CAD_GRD',
        ]);

        // 整理用户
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

        // 整理商品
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
            "is_package" => true,
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertStatus(200);

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $outbound->state = 'uncharged';
        $outbound->save();

        // 整理美元仓库
        $warehouse = Warehouse::query()->find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 1,
                'currency' => Warehouse::CURRENCY_USD,
            ]);
        }
        $warehouse->currency = Warehouse::CURRENCY_USD;
        $warehouse->save();
        // 绑定仓储渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'UPS_GRD',
        ]);

        // 整理用户
        $user->default_warehouse = $warehouse->id;
        $user->save();

        // 整理商品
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
                "country" => "US",
                "contact_name" => "	Carsen Anderson",
                "state" => "TX",
                "city" => "Dallas",
                "street1" => "6303 Fox Trl",
                "postal_code" => '75248',
                "phone" => "(859) 492-7596"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'UPS_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_package" => true,
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertStatus(200);

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $outbound->state = 'uncharged';
        $outbound->save();

        $this->artisan('sys:calculate-user_uncharged');

        // 从缓存中验证结果
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user->id);
        $this->assertGreaterThan(0, $outboundUncharged);
        $outboundCADUncharged = CalculateUserUncharged::getUserOutBoundCADUncharged($user->id);
        $this->assertGreaterThan(0, $outboundCADUncharged);
    }
}

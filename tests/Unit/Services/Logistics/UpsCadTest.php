<?php

namespace Logistics;

use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Logistics\Carrier;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class UpsCadTest extends \Tests\TestCase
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
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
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
     * 验证渠道获取label时候，请求参数一些关键数据是否正确
     * @group test-channel-get-label-ok
     * @return void
     */
    public function testChannelOrderPostCadGetLabel()
    {
        $warehouse = factory(Warehouse::class)->create([
            'id' => 12,
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        // 绑定仓库渠道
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
            "shipping_channel_key" => 'POST_CAD',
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

        // --------------- 测试 UPS 相关
        $response = $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData);
        if ($response->status() !== 200) {
            print_r($response->content());
        }

        /** @var OutboundOrder $outbound */
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $api = $outbound->getChannelApi();

        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getLabelRequest');
        $reflectionMethod->setAccessible(true); // 设置方法可访问

        // 调用 protected 方法并断言结果
        $result = $reflectionMethod->invoke($api);
        // 开始进行断言
        $this->assertEquals(json_encode(['orderId' => "{$outbound->getOrderId()}"]), json_encode($result['meta']));
    }

    /**
     * 验证渠道获取label时候，请求参数一些关键数据是否正确
     * @group test-channel-get-label-ok
     * @return void
     */
    public function testChannelOrderUpsCadGetLabel()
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

        // --------------- 测试 UPS 相关
        $response = $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData);
        if ($response->status() !== 200) {
            print_r($response->content());
        }

        /** @var OutboundOrder $outbound */
        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $api = $outbound->getChannelApi();

        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getLabelRequest');
        $reflectionMethod->setAccessible(true); // 设置方法可访问

        // 调用 protected 方法并断言结果
        $result = $reflectionMethod->invoke($api);
        // 开始进行断言
        $this->assertEquals('张三', $result['shipTo']['name']);
        $this->assertEquals('2017X5', $result['meta']['shipperNumber']);
        $this->assertEquals('11', $result['meta']['serviceCode']);
    }
}

<?php

namespace Tests\Feature\Home;

use App\User;
use App\Warehouse;
use Tests\FeatureTestCase;
use Illuminate\Http\UploadedFile;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckInboundControllerTest extends FeatureTestCase
{
    use WithFaker;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 入单创建成功
     */
    public function test_create_inbound_success()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => $this->faker->randomElement(['express','partly','full']),
                'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到亚马逊
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipment_id' => $this->faker->numerify("FBA#########"),
                        'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
                        'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                        'is_custom' => $this->faker->boolean(),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postal_code' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ],
                    [ // 配送到私人地址
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'tracking_number' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postal_code' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ],
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
               ]
            ]
        )->assertStatus(200);
    }
    /**
     * 入单创建成功 - 快递单无柜号
     */
    public function test_create_inbound_without_container_number_success()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到亚马逊
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipment_id' => $this->faker->numerify("FBA#########"),
                        'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
                        'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                        'is_custom' => $this->faker->boolean(),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postal_code' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ]
               ]
            ]
        )->assertStatus(200);
    }
    /**
     * 入单创建失败 - 未包含出单
     */
    public function test_create_inbound_without_outbound_fail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => []
            ]
        )->assertStatus(422)
        ->assertSeeText('\u81f3\u5c11\u9700\u8981\u5305\u542b1\u4e2a\u64cd\u4f5c\u6761\u76ee'); // 至少需要包含1个操作条目
    }
    /**
     * 入单创建失败 - 仓库不支持卡车服务
     */
    public function test_create_inbound_with_no_truck_service_warehouse_fail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create();
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
                ]
            ]
        )->assertStatus(422)
        ->assertSeeText('\u9009\u62e9\u7684\u4ed3\u5e93\u4e0d\u652f\u6301\u5361\u8f66\u4e1a\u52a1'); //选择的仓库不支持卡车业务
    }
    /**
     * 查看入单详情 - 成功
     */
    public function test_inbound_show_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->get(
            route("truck.inbound-orders.show", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 查看入单列表 - 成功
     */
    public function test_inbound_list_success()
    {
        $user = User::find(80000);
        $params = [
            'state' => $this->faker->randomElement([
                TruckInboundOrder::STATE_DRAFT,
                TruckInboundOrder::STATE_SUBMITTED,
                TruckInboundOrder::STATE_PROCESSING,
                TruckInboundOrder::STATE_FINISHED,
                TruckInboundOrder::STATE_UNCHARGED
            ]),
            'inbound_type' => $this->faker->randomElement([
                TruckInboundOrder::TYPE_EXPRESS,
                TruckInboundOrder::TYPE_FULL,
                TruckInboundOrder::TYPE_PARTLY
            ]),
            'inbound_sn' => $this->faker->numerify('TI8###########'),
            'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'warehouse_id' => $this->faker->numerify('###########'),
            'shipping_mark' => $this->faker->regexify('[A-Z\d]{30}'),
            'orderDir' => $this->faker->randomElement(['asc','desc']),
            'orderBy' => $this->faker->randomElement(['state','created_at']),
        ];
        foreach ($params as $key => $value) {
            $this->signIn($user)->get(
                route("truck.inbound-orders.index", [$key => $value]),
            )->assertStatus(200);
        }
    }
    /**
     * 作废入单 - 成功
     */
    public function test_inbound_destroy_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.inbound-orders.destroy", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 作废入单失败- 非草稿
     */
    public function test_inbound_destroy_with_wrong_state_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        $inbound->state = $this->faker->randomElement([
            TruckInboundOrder::STATE_SUBMITTED,
            TruckInboundOrder::STATE_PROCESSING,
            TruckInboundOrder::STATE_FINISHED,
            TruckInboundOrder::STATE_UNCHARGED
        ]);
        $inbound->save();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.inbound-orders.destroy", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(422)
        ->assertSeeText('\u60a8\u4e0d\u80fd\u4f5c\u5e9f\u8fd9\u4e2a\u5e93\u5185\u64cd\u4f5c\u5355'); //您不能作废这个库内操作单
    }
    /**
     * 批量创建入单
     */
    public function test_batch_create_inbound_success()
    {
        $path = 'tests/files/test_truck_inbound_import.xlsx';
        $user = User::find(80000);
        $warehouse = Warehouse::find(1);
        $warehouse->has_truck_service = true;
        $warehouse->save();
        $this->assertFileExists($path);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.batch-store"),
            ['file' => new UploadedFile($path, 'test.xlsx')]
        )->assertStatus(200);
        // 成功导入1条入单, 4条出单
        $this->assertEquals(1, TruckInboundOrder::count());
        $this->assertEquals(4, TruckOutboundOrder::count());
    }
}

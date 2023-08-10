<?php

namespace Tests\Http\Controllers\Api\V1;

use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\User;
use App\Warehouse;
use App\OrderAddress;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckInboundControllerTest extends FeatureTestCase
{
    use WithFaker;

    protected $user;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => []
        ]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }
    /**
     * 入单创建成功
     * @group TruckService
     */
    public function testCreateInboundSuccess()
    {
        $warehouse = Warehouse::query()->find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 1,
                'has_truck_service' => true,
            ]);
        }

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route("api.v1.truckInboundOrderStore"),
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
     * 查看入单详情 - 成功
     * @group TruckService
     */
    public function testInboundShowSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v1.truckInboundOrderShow", ['id' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 查看入单列表 - 成功
     * @group TruckService
     */
    public function testInboundListSuccess()
    {
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->get(
            route("api.v1.truckInboundOrderIndex"),
        )->assertStatus(200);
    }
    /**
     * 作废入单 - 成功
     * @group TruckService
     */
    public function testInboundDestroySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->postJson(
            route("api.v1.truckInboundOrderDelete", ['order_id' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 提交入单 - 成功
     * @group TruckService
     */
    public function testInboundSubmitSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $user = User::find($outbound->user_id);
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->postJson(
            route("api.v1.truckInboundOrderSubmit", ['order_id' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 提交入单失败 - 非法用户
     * @group TruckService
     */
    public function testInboundSubmitWithWrongUserFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route("api.v1.truckInboundOrderSubmit", ['order_id' => $outbound->inbound_id]),
        )->assertStatus(400);
    }
    /**
     * 提交入单失败 - 已提交入单
     * @group TruckService
     */
    public function testInboundSubmitWithSubmittedFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->inboundOrder->state = TruckInboundOrder::STATE_SUBMITTED;
        $outbound->inboundOrder->save();
        $user = $outbound->user;
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->postJson(
            route("api.v1.truckInboundOrderSubmit", ['order_id' => $outbound->inbound_id]),
        )->assertStatus(400);
    }
    /**
     * 用户未开通卡车业务
     * @group TruckService
     */
    public function testUserWithNullTruckServiceFail()
    {
        $user = factory(User::class)->create();
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v1.truckInboundOrderSubmit")
        )->assertStatus(400)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}

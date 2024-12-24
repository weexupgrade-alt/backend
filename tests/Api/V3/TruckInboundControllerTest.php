<?php

namespace Tests\Api\V3;

use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OrderAddress;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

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
        $this->user->can_use_truck_service = true;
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
            route("api.v3.trucks.inbound-orders.store"),
            [
                'erpName' => User::ERP_MABANG,
                'inboundType' => $this->faker->randomElement(['express','partly','full']),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'warehouseId' => $warehouse->id,
                'outboundOrders' => [
                    [ // 配送到亚马逊
                        'outboundType' => $this->faker->randomElement(['express','truck','hold','other']),
                        'shippingMark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipmentId' => $this->faker->numerify("FBA#########"),
                        'warehouseCode' => $this->faker->regexify('[A-Z\d]{4}'),
                        'amazonRef' => $this->faker->regexify('[A-Z\d]{8}'),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actualWeight' => $this->faker->randomFloat(2, 1, 10000),
                        'isCustom' => $this->faker->boolean(),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postalCode' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ],
                    [ // 配送到私人地址
                        'outboundType' => $this->faker->randomElement(['express','truck','hold','other']),
                        'trackingNumber' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shippingMark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'isCustom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actualWeight' => $this->faker->randomFloat(2, 1, 10000),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postalCode' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ],
                    [ // 配送到至美通
                        'outboundType' => $this->faker->randomElement(['express','truck','hold','other']),
                        'ziptoRef' => $this->faker->numerify('BA###############'),
                        'shippingMark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'isCustom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actualWeight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
                ]
            ]
        )->assertStatus(200);
    }
    /**
     * 查看入单详情 - 成功
     * @group TruckService321
     */
    public function testInboundShowSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->json(
            'GET',
            'api/v3/trucks/inbound-orders/' . $outbound->inbound_id,
            ['erpName' => User::ERP_MABANG]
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
        ])->json(
            'GET',
            route("api.v3.trucks.inbound-orders.index"),
            ['erpName' => User::ERP_MABANG]
        )->assertStatus(200);
    }
    /**
     * 作废入单 - 成功
     * @group TruckService323
     */
    public function testInboundDestroySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->json(
            'delete',
            "api/v3/trucks/inbound-orders/" . $outbound->inbound_id,
            ['erpName' => User::ERP_MABANG]
        )->assertStatus(200);
    }
    /**
     * 提交入单 - 成功
     * @group TruckService12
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
        ])->json(
            'PUT',
            'api/v3/trucks/inbound-orders/submit/' . $outbound->inbound_id,
            ['erpName' => User::ERP_MABANG]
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
        ])->json(
            'PUT',
            'api/v3/trucks/inbound-orders/submit/' . $outbound->inbound_id,
            ['erpName' => User::ERP_MABANG]
        )->assertStatus(422);
    }
    /**
     * 提交入单失败 - 已提交入单
     * @group TruckService32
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
        ])->json(
            'PUT',
            'api/v3/trucks/inbound-orders/submit/' . $outbound->inbound_id,
            ['erpName' => User::ERP_MABANG]
        )->assertStatus(422);
    }
    /**
     * 用户未开通卡车业务
     * @group TruckService33
     */
    public function testUserWithNullTruckServiceFail()
    {
        $user = $this->user;
        $user->can_use_truck_service = false;
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v3.trucks.inbound-orders.index")
        )->assertStatus(422)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}

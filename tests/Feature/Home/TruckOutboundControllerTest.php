<?php

namespace Tests\Feature\Home;

use App\User;
use App\OrderAddress;
use App\BulkOutboundOrder;
use Tests\FeatureTestCase;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckOutboundControllerTest extends FeatureTestCase
{
    use WithFaker;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 出单创建成功
     */
    public function test_create_outbound_success()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [
                'inbound_id' => $inbound->id,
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
        )->assertStatus(200);
    }
    /**
     * 出单创建失败 -配送至亚马逊
     */
    public function test_create_outbound_with_invalid_input_fail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $params = [
            'inbound_id' => $inbound->id,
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
        ];
        $invalid = [
            'inbound_id' => $this->faker->numerify('TI###########'),
            'outbound_type' => $this->faker->sentence(),
            'shipping_mark' => $this->faker->sentence(),
            'shipment_id' => $this->faker->numerify("FBA##########"),
            'warehouse_code' => $this->faker->lexify('?????'),
            'amazon_ref' => $this->faker->sentence(),
            'count' => $this->faker->numberBetween(-1000, -1),
            'volume' => $this->faker->randomFloat(2, -100, -1),
            'actual_weight' => $this->faker->randomFloat(2, -100, -1),
            'is_custom' => null,
            'country' => $this->faker->regexify('[A-Z]{3}'),
            'state' => $this->faker->regexify('[A-Z]{3}'),
            'street1' => null,
            'postal_code' => $this->faker->regexify('\d{11,15}'),
            'phone' => null,
        ];
        foreach ($invalid as $key => $value) {
            $tmp = $params;
            $tmp[$key] = $value;
            $this->signIn($user)->postJson(
                route("truck.outbound-orders.store"),
                $tmp
            )->assertStatus(422);
        }
    }
    /**
     * 出单创建 - 提交检查失败
     */
    public function test_create_outbound_and_submit_fail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到至美通
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'zipto_ref' => $this->faker->numerify('BA###############'),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            ]
        )->assertStatus(200);
        $inbound->refresh();
        try {
            $inbound->outboundOrders->first()->checkValid();
        } catch (\Throwable $th) {
            $this->assertInstanceOf(LogicException::class, $th);
        }
    }
    /**
     * 出单创建 - 提交检查已完成头程失败
     */
    public function test_create_outbound_with_wrong_ba_fail()
    {
        $bulk = factory(BulkOutboundOrder::class)->create();
        $bulk->state = BulkOutboundOrder::STATE_FINISHED;
        $bulk->save();
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到至美通
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'zipto_ref' => $bulk->orderId,
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            ]
        )->assertStatus(200);
        $inbound->refresh();
        try {
            $inbound->outboundOrders->first()->checkValid();
        } catch (\Throwable $th) {
            $this->assertInstanceOf(LogicException::class, $th);
        }
    }
    /**
     * 出单获取详情成功
     */
    public function test_show_outbound_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->get(
            route("truck.outbound-orders.show", ['outbound_order' => $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单获取列表成功
     */
    public function test_list_outbound_success()
    {
        $user = User::find(80000);
        $params = [
            'state' => $this->faker->randomElement([
                TruckOutboundOrder::STATE_DRAFT,
                TruckOutboundOrder::STATE_PAUSED,
                TruckOutboundOrder::STATE_REQUEST_PAUSE,
                TruckOutboundOrder::STATE_SORTED,
                TruckOutboundOrder::STATE_WAITING,
                TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
                TruckOutboundOrder::STATE_UNCHARGED,
                TruckOutboundOrder::STATE_FINISHED,
            ]),
            'outbound_type' => $this->faker->randomElement([
                TruckOutboundOrder::TYPE_EXPRESS,
                TruckOutboundOrder::TYPE_HOLD,
                TruckOutboundOrder::TYPE_OTHER,
                TruckOutboundOrder::TYPE_TRUCK,
            ]),
            'outbound_dest' => $this->faker->randomElement([
                TruckOutboundOrder::DEST_AMAZON,
                TruckOutboundOrder::DEST_PRIVATE,
                TruckOutboundOrder::DEST_ZIPTO,
            ]),
            'shipping_mark' => $this->faker->regexify('[A-Z\d]{30}'),
            'warehous_id' => $this->faker->numerify('############'),
            'orderBy' => $this->faker->randomElement(['state','created_at']),
            'orderDir' => $this->faker->randomElement(['asc','desc'])
        ];
        foreach ($params as $key => $value) {
            $this->signIn($user)->get(
                route("truck.outbound-orders.index", [$key => $value])
            )->assertStatus(200);
        }
    }
    /**
     * 出单作废成功
     */
    public function test_destroy_outbound_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.outbound-orders.destroy", ['outbound_order' => $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单作废失败 - 非草稿
     */
    public function test_destroy_outbound_with_wrong_state_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement([
            TruckOutboundOrder::STATE_PAUSED,
            TruckOutboundOrder::STATE_REQUEST_PAUSE,
            TruckOutboundOrder::STATE_SORTED,
            TruckOutboundOrder::STATE_WAITING,
            TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
            TruckOutboundOrder::STATE_UNCHARGED,
            TruckOutboundOrder::STATE_FINISHED,
        ]);
        $outbound->save();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.outbound-orders.destroy", ['outbound_order' => $outbound->id])
        )->assertStatus(422);
    }
}

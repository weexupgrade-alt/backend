<?php

namespace Tests\Feature\Home;

use App\User;
use Carbon\Carbon;
use App\OrderAddress;
use App\WarehouseEntry;
use App\BulkWarehouseEntry;
use Tests\FeatureTestCase;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckOutboundControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => [
                'return' => $this->getTruckOutboundChargesMockData()
            ]
        ]);
    }
    /**
     * 出单创建成功
     *
     * @group TruckService
     */
    public function testCreateOutboundSuccess()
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
                'count' => $this->faker->numberBetween(1000, 10000),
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
     *
     * @group TruckService
     */
    public function testCreateOutboundWithInvalidInputFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $params = [
            'inbound_id' => $inbound->id,
            'outbound_type' => $this->faker->randomElement([TruckOutboundOrder::TYPE_EXPRESS,TruckOutboundOrder::TYPE_TRUCK]),
            'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
            'shipment_id' => $this->faker->numerify("FBA#########"),
            'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
            'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
            'count' => $this->faker->numberBetween(1000, 10000),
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
     * 出单创建 - 失败缺失 inbound_id
     *
     * @group TruckService
     */
    public function testCreateOutboundWithNullInboundIdFail()
    {
        $this->expectExceptionMessage("库内操作单ID必填");
        TruckOutboundOrder::create(
            [
            'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
            'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
            'shipment_id' => $this->faker->numerify("FBA#########"),
            'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
            'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
            'count' => $this->faker->numberBetween(1000, 10000),
            'volume' => $this->faker->randomFloat(2, 1, 10000),
            'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            'is_custom' => $this->faker->boolean(),
            ]
        );
    }
    /**
     * 出单创建 - 至美通头程单号填写不正确
     *
     * @group TruckService
     */
    public function testCreateOutboundAndSubmitWithWrongNoFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到至美通
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'zipto_ref' => $this->faker->numerify('BA1##############'),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            ]
        )->assertStatus(200);
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }
    /**
     * 出单提交 - 至美通头程单缺失
     *
     * @group TruckService
     */
    public function testCreateOutboundAndSubmitWithNullBaNoFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->outbound_dest = TruckOutboundOrder::DEST_ZIPTO;
        $outbound->zipto_ref = null;
        $this->expectException(LogicException::class);
        $outbound->checkValid();
    }
    /**
     * 出单提交 - 电话或邮件至少填写一个
     *
     * @group TruckService
     */
    public function testCreateOutboundAndSubmitWithNullPhonAndEmailFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'zipto_ref' => null,
            'outbound_type' => TruckOutboundOrder::TYPE_EXPRESS
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            ]
        );
        $this->expectException(LogicException::class);
        $outbound->checkValid();
    }
    /**
     * 出单提交 - 仓库不可用或没有卡车服务
     *
     * @group TruckService
     */
    public function testCreateOutboundAndSubmitWithNullTruckServiceWarehouseFail()
    {
        $warehouse = factory(Warehouse::class)->create();
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->warehouse_id = $warehouse->id;
        $this->expectExceptionMessage("选定的仓库不可用或没有卡车服务");
        $outbound->checkValid();
    }
    /**
     * 出单创建 - 提交检查失败亚马逊相关参数shipment_id错误
     *
     * @group TruckService
     */
    public function testCreateOutboundWithWrongAmazonInvalidShipmentIdFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->outbound_dest = TruckOutboundOrder::DEST_AMAZON;
        $outbound->shipment_id = $this->faker->word();
        $this->expectException(LogicException::class);
        $outbound->checkValid();
    }
    /**
     * 出单创建 - 至美通头程单未找到
     *
     * @group TruckService
     */
    public function testCreateOutboundAndSubmitWithIntvalidNoFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到至美通
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'zipto_ref' => $this->faker->numerify('BA8##############'),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            ]
        )->assertStatus(200);
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }
    /**
     * 出单创建 - 提交检查失败-已完成大宗头程
     *
     * @group TruckService
     */
    public function testCreateOutboundWithWrongBulkEntryFail()
    {
        $bulk = factory(BulkWarehouseEntry::class)->create();
        $bulk->state = BulkWarehouseEntry::STATE_ON_SHELVES;
        $bulk->save();
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到至美通
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'zipto_ref' => $bulk->entryId,
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            ]
        )->assertStatus(200);
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }
    /**
     * 出单创建 - 提交检查失败-已完成头程
     *
     * @group TruckService
     */
    public function testCreateOutboundWithWrongEntryFail()
    {
        $entry = factory(WarehouseEntry::class)->create();
        $entry->state = WarehouseEntry::STATE_ON_SHELVES;
        $entry->save();
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到至美通
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'zipto_ref' => $entry->entryId,
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
            ]
        )->assertStatus(200);
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }
    /**
     * 出单不包含地址校验失败
     *
     * @group TruckService
     */
    public function testUpdateOutboundAndSubmitWithNullAddressFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'zipto_ref' => null,
            'outbound_type' => TruckOutboundOrder::TYPE_EXPRESS
            ]
        );
        $outbound->outbound_dest = $this->faker->randomElement(
            [
            TruckOutboundOrder::DEST_AMAZON,
            TruckOutboundOrder::DEST_PRIVATE,
            ]
        );
        $outbound->save();
        $this->expectException(LogicException::class);
        $outbound->checkValid();
    }
    /**
     * 出单创建 - 提交检查失败亚马逊相关参数错误缺 shipmnent_id
     *
     * @group TruckService
     */
    public function testCreateOutboundWithWrongAmazonMissingShipmentIdFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到亚马逊
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
                'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
                'count' => $this->faker->numberBetween(1000, 10000),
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
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }
    /**
     * 出单创建 - 提交检查失败亚马逊相关参数错误缺 amazon_ref
     *
     * @group TruckService
     */
    public function testCreateOutboundWithWrongAmazonMissingRefFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到亚马逊
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'shipment_id' => $this->faker->numerify("FBA#########"),
                'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
                'count' => $this->faker->numberBetween(1000, 10000),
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
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }
    /**
     * 出单创建 - 提交检查失败亚马逊相关参数错误缺 warehouse_code
     *
     * @group TruckService
     */
    public function testCreateOutboundWithWrongAmazonMissingWarehouseCodeFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->postJson(
            route("truck.outbound-orders.store"),
            [ // 配送到亚马逊
                'inbound_id' => $inbound->id,
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'shipment_id' => $this->faker->numerify("FBA#########"),
                'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
                'count' => $this->faker->numberBetween(1000, 10000),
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
        $inbound->refresh();
        $this->expectException(LogicException::class);
        $inbound->outboundOrders->first()->checkValid();
    }

    /**
     * 出单获取详情成功
     *
     * @group TruckService
     */
    public function testShowOutboundSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = $outbound->user;
        $res = $this->signIn($user)->get(
            route("truck.outbound-orders.show", ['outbound_order' => $outbound->id])
        )->assertStatus(200)->decodeResponseJson();
        $config = $this->getTruckOutboundChargesMockData(); // 用户面板设置的费用
        $nameArr = array_column($res['data']['charge_items'], 'name');
        foreach ($config as $configVal) {
            if ($configVal['name'] == 'UNLOADING') { // 操作条目不包含卸柜费
                continue;
            }
            $this->assertContains($configVal['name'], $nameArr);
            $idx = array_search($configVal['name'], $nameArr);
            $this->assertEquals($configVal['price'], $res['data']['charge_items'][$idx]['price']);
        }
    }
    /**
     * 出单获取列表成功
     *
     * @group TruckService
     */
    public function testListOutboundSuccess()
    {
        $user = User::find(80000);
        $params = [
            'state' => $this->faker->randomElement(
                [
                TruckOutboundOrder::STATE_DRAFT,
                TruckOutboundOrder::STATE_PAUSED,
                TruckOutboundOrder::STATE_REQUEST_PAUSE,
                TruckOutboundOrder::STATE_SORTED,
                TruckOutboundOrder::STATE_WAITING_FOR_SORT,
                TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
                TruckOutboundOrder::STATE_UNCHARGED,
                TruckOutboundOrder::STATE_FINISHED,
                ]
            ),
            'outbound_type' => $this->faker->randomElement(
                [
                TruckOutboundOrder::TYPE_EXPRESS,
                TruckOutboundOrder::TYPE_HOLD,
                TruckOutboundOrder::TYPE_OTHER,
                TruckOutboundOrder::TYPE_TRUCK,
                ]
            ),
            'outbound_dest' => $this->faker->randomElement(
                [
                TruckOutboundOrder::DEST_AMAZON,
                TruckOutboundOrder::DEST_PRIVATE,
                TruckOutboundOrder::DEST_ZIPTO,
                ]
            ),
            'shipping_mark' => $this->faker->regexify('[A-Z\d]{30}'),
            'container_number' => $this->faker->regexify('[A-Z\d]{3,11}'),
            'warehouse_id' => $this->faker->numerify('############'),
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
     *
     * @group TruckService
     */
    public function testDestroyOutboundSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.outbound-orders.destroy", ['outbound_order' => $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单作废失败 - 非草稿
     *
     * @group TruckService
     */
    public function testDestroyOutboundWithWrongStateFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement(
            [
            TruckOutboundOrder::STATE_PAUSED,
            TruckOutboundOrder::STATE_REQUEST_PAUSE,
            TruckOutboundOrder::STATE_SORTED,
            TruckOutboundOrder::STATE_WAITING_FOR_SORT,
            TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
            TruckOutboundOrder::STATE_UNCHARGED,
            TruckOutboundOrder::STATE_FINISHED,
            ]
        );
        $outbound->save();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.outbound-orders.destroy", ['outbound_order' => $outbound->id])
        )->assertStatus(422);
    }
    /**
     * 出单更新参数成功
     *
     * @group TruckService
     */
    public function testUpdateOutboundParamSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = $outbound->user;
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                'is_custom' => $this->faker->boolean(),
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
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
     * 出单更新失败 - 地址非法输入
     *
     * @group TruckService
     */
    public function testUpdateOutboundWithInvalidParamFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $params = [
            'country' => $this->faker->regexify('[A-Z]{2}'),
            'state' => $this->faker->regexify('[A-Z]{2}'),
            'city' => $this->faker->word(),
            'street1' => $this->faker->sentence(),
            'street2' => $this->faker->sentence(),
            'postal_code' => $this->faker->regexify('\d{5,10}'),
        ];
        $invalid = [
            'country' => $this->faker->regexify('[A-Z]{3}'),
            'state' => $this->faker->regexify('[A-Z]{3}'),
            'postal_code' => $this->faker->regexify('\d{11}'),
        ];
        $user = $outbound->user;
        foreach ($invalid as $key => $value) {
            $tmp = $params;
            $tmp[$key] = $value;
            $this->signIn($user)->patchJson(
                route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
                $tmp
            )->assertStatus(422);
        }
    }
    /**
     * 出单更新失败 - 非草稿
     *
     * @group TruckService
     */
    public function testUpdateOutboundWithWrongStateFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement(
            [
            TruckOutboundOrder::STATE_SORTED,
            TruckOutboundOrder::STATE_WAITING_FOR_SORT,
            TruckOutboundOrder::STATE_UNCHARGED,
            TruckOutboundOrder::STATE_FINISHED,
            ]
        );
        $outbound->save();
        $this->signIn($outbound->user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                'shipping_mark' => $this->faker->regexify('[A-Z\d]{30}'),
                'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            ]
        )->assertStatus(422)
            ->assertSeetext('\u60a8\u4e0d\u80fd\u7f16\u8f91\u8fd9\u4e2a\u64cd\u4f5c\u6761\u76ee');// 您不能编辑这个操作条目
    }
    /**
     * 出单更新失败 - 非法用户
     *
     * @group TruckService
     */
    public function testUpdateOutboundWithWrongUserFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find(80000);
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'outbound_type' => $this->faker->word(),
            ]
        )->assertStatus(422);
    }
    /**
     * 出单更新失败 - 非法ID
     *
     * @group TruckService
     */
    public function testUpdateOutboundWithWrongIdFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->inbound_id]),
            [
                'outbound_type' => $this->faker->word(),
            ]
        )->assertStatus(422);
    }
    /**
     * 出单更新失败 - 请求非法 event
     *
     * @group TruckService
     */
    public function testUpdateOutboundWithWrongEventFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'event' => $this->faker->randomElement(
                    [
                    'sort','confirm_pause','ready','finish'
                    ]
                ),
            ]
        )->assertStatus(422)
            ->assertSeeText('\u60a8\u4e0d\u80fd\u89e6\u53d1\u8be5\u4e8b\u4ef6'); //您不能触发该事件
    }
    /**
     * 出单更新失败 - 非自提请求自提事件
     *
     * @group TruckService
     */
    public function testOutboundRequestCustomPickFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => false,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $user = User::find($outbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'event' => 'request_custom_pick',
            ]
        )->assertStatus(422)
            ->assertSeeText('\u975e\u81ea\u63d0\u4e0d\u80fd\u6267\u884c\u6b64\u4e8b\u4ef6'); //非自提不能执行此事件
    }
    /**
     * 出单更新自提参数成功
     *
     * @group TruckService
     */
    public function testOutboundUpdateInfoRequestCustomPickSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $user = User::find($outbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'custom_contact' => $this->faker->word(),
                'custom_mobile' => $this->faker->numerify('###########'),
                'custom_pick_time' => Carbon::now()->addDay(),
                'event' => 'request_custom_pick',
            ]
        )->assertStatus(200);
    }
    /**
     * 出单更新失败 - 更新自提无关参数
     *
     * @group TruckService
     */
    public function testOutboundUpdateWorngInfoRequestCustomPickFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
                'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $user = User::find($outbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'custom_contact' => $this->faker->word(),
                'custom_mobile' => $this->faker->numerify('###########'),
                'custom_pick_time' => Carbon::now()->addDay(),
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'event' => 'request_custom_pick',
            ]
        )->assertStatus(422)
            ->assertSeeText('\u60a8\u4e0d\u80fd\u7f16\u8f91\u5176\u5b83\u65e0\u5173\u5b57\u6bb5'); //您不能编辑其它无关字段
    }
    /**
     * 出单更新自提参数失败 - 缺少参数
     *
     * @group TruckService
     */
    public function testOutboundUpdatePartialInfoRequestCustomPickFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
                'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
                'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $user = User::find($outbound->user_id);
        $data = [
            'custom_contact' => $this->faker->word(),
            'custom_mobile' => $this->faker->numerify('###########'),
            'custom_pick_time' => Carbon::now()->addDay(),
        ];
        foreach (array_keys($data) as $key) {
            $outbound->refresh();
            $outbound->custom_contact = null;
            $outbound->custom_mobile = null;
            $outbound->custom_pick_time = null;
            $outbound->save();
            $tmp = $data;
            unset($tmp[$key]);
            $tmp['event'] = 'request_custom_pick';
            $this->signIn($user)->patchJson(
                route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
                $tmp,
            )->assertStatus(422)
                ->assertSeeText('\u8bf7\u586b\u5199'); //请填写 XXX
        }
    }
    /**
     * 出单暂存恢复成功
     *
     * @group TruckService
     */
    public function testOutboundHoldContinueSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
                'outbound_type' => TruckOutboundOrder::TYPE_HOLD,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_PAUSED);
        $user = $outbound->user;
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
                'event' => 'continue',
            ]
        )->assertStatus(200);
    }
    /**
     * 出单暂存恢复失败 - 未指定送货方式
     *
     * @group TruckService
     */
    public function testOutboundHoldContinueWithoutChangeTypeFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
                'outbound_type' => TruckOutboundOrder::TYPE_HOLD,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_PAUSED);
        $user = $outbound->user;
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'event' => 'continue',
            ]
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u4fee\u6539\u53d1\u8d27\u7c7b\u578b'); //请修改发货类型
    }
    /**
     * 出单暂存恢复失败 - 未指定送货方式
     *
     * @group TruckService
     */
    public function testOutboundHoldContinueWithExtraInfoFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
                'outbound_type' => TruckOutboundOrder::TYPE_HOLD,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_PAUSED);
        $user = $outbound->user;
        $this->signIn($user)->patchJson(
            route("truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
                'count' => $this->faker->numberBetween(1000, 10000),
                'volume' => $this->faker->randomFloat(2, 1, 10000),
                'event' => 'continue',
            ]
        )->assertStatus(422)
            ->assertSeeText('\u60a8\u4e0d\u80fd\u7f16\u8f91\u5176\u5b83\u65e0\u5173\u5b57\u6bb5'); //您不能编辑其它无关字段
    }
}

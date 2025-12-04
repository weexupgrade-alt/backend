<?php

namespace Tests\Feature\Http\Controllers\Truck;

use App\ChargeDetail;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OrderAddress;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OutboundOrdersAdminControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => []
        ]);
    }
    /**
     * 出单获取详情成功
     *
     * @group TruckService
     */
    public function testShowSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $this->adminSignIn()->get(
            route("admin.truck.outbound-orders.show", ['outbound_order' => $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单获取列表-成功
     *
     * @group TruckService
     */
    public function testIndexSuccess()
    {
        $this->adminSignIn()->get(
            route("admin.truck.outbound-orders.index"),
        )->assertStatus(200);
    }
    /**
     * 出单作废成功
     *
     * @group TruckService
     */
    public function testDestroySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement(
            [
            TruckOUtboundOrder::STATE_DRAFT,
            TruckOutboundOrder::STATE_PAUSED,
            TruckOutboundOrder::STATE_REQUEST_PAUSE,
            TruckOutboundOrder::STATE_SORTED,
            TruckOutboundOrder::STATE_WAITING_FOR_SORT,
            TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
            ]
        );
        $outbound->save();
        $this->adminSignIn()->deleteJson(
            route("admin.truck.outbound-orders.destroy", ['outbound_order' => $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单作废失败 - 已完成或未扣费
     *
     * @group TruckService
     */
    public function testDestroyWhenWrongStateFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement(
            [
            TruckOutboundOrder::STATE_UNCHARGED,
            TruckOutboundOrder::STATE_FINISHED,
            ]
        );
        $outbound->save();
        $this->adminSignIn()->deleteJson(
            route("admin.truck.outbound-orders.destroy", ['outbound_order' => $outbound->id])
        )->assertStatus(422);
    }
    /**
     * 出单更新失败 - 已完成
     *
     * @group TruckService
     */
    public function testUpdateWhenFinishedStateFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_FINISHED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['shipping_fee' => 1 ]
        )->assertStatus(422)
            ->assertSeeText('\u60a8\u4e0d\u80fd\u7f16\u8f91\u8fd9\u4e2a\u64cd\u4f5c\u6761\u76ee'); //您不能编辑这个操作条目
    }
    /**
     * 出单更新失败 - 运费输入不正确
     *
     * @group TruckService
     */
    public function testUpdateWhenInvalidShippingFeeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['shipping_fee' => $this->faker->numberBetween(-100, -1) ]
        )->assertStatus(422)
            ->assertSeeText('\u8fd0\u8d39\u8f93\u5165\u4e0d\u6b63\u786e'); //运费输入不正确
    }
    /**
     * 出单更新失败 - 非法输入
     *
     * @group TruckService
     */
    public function testUpdateWhenInvalidInputFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $invalid = [
            'outbound_type' => $this->faker->sentence(),
            'shipping_mark' => $this->faker->sentence(),
            'shipment_id' => $this->faker->numerify("FBA##########"),
            'warehouse_code' => $this->faker->lexify('?????'),
            'count' => $this->faker->numberBetween(-1000, -1),
            'volume' => $this->faker->randomFloat(2, -100, -1),
            'actual_weight' => $this->faker->randomFloat(2, -100, -1),
        ];
        foreach ($invalid as $key => $value) {
            $this->adminSignIn()->patchJson(
                route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
                [$key => $value]
            )->assertStatus(422);
        }
    }
    /**
     * 出单更新失败 - 非法地址输入
     *
     * @group TruckService
     */
    public function testUpdateWhenInvalidAddressFails()
    {
        $address = [
            'country' => $this->faker->regexify('[A-Z]{2}'),
            'state' => $this->faker->regexify('[A-Z]{2}'),
            'city' => $this->faker->word(),
            'street1' => $this->faker->sentence(),
            'postal_code' => $this->faker->regexify('\d{10}'),
            'email' => $this->faker->email(),
        ];
        $invalid = [
            'country' => $this->faker->regexify('[A-Z]{3}'),
            'state' => $this->faker->regexify('[A-Z]{3}'),
            'postal_code' => $this->faker->regexify('\d{11}'),
            'email' => $this->faker->sentence(),
        ];
        $outbound = factory(TruckOutboundOrder::class)->create();
        foreach ($invalid as $key => $value) {
            $tmp = $address;
            $tmp[$key] = $value;
            $this->adminSignIn()->patchJson(
                route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
                $tmp
            )->assertStatus(422);
        }
    }
    /**
     * 出单更新地址失败 - 电话和邮件地址必须填写一个
     *
     * @group TruckService
     */
    public function testUpdateWhenNullPhoneAndEmailFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'country' => $this->faker->regexify('[A-Z]{2}'),
                'state' => $this->faker->regexify('[A-Z]{2}'),
                'city' => $this->faker->word(),
                'street1' => $this->faker->sentence(),
                'postal_code' => $this->faker->regexify('\d{10}'),
            ]
        )->assertStatus(422)
            ->assertSeeText('\u7535\u8bdd\u548c\u90ae\u4ef6\u5730\u5740\u5fc5\u987b\u586b\u5199\u4e00\u4e2a'); //电话和邮件地址必须填写一个
    }
    /**
     * 出单更新地址成功
     *
     * @group TruckService
     */
    public function testUpdateWhenAddressSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'country' => $this->faker->regexify('[A-Z]{2}'),
                'state' => $this->faker->regexify('[A-Z]{2}'),
                'city' => $this->faker->word(),
                'street1' => $this->faker->sentence(),
                'postal_code' => $this->faker->regexify('\d{10}'),
                'phone' => $this->faker->numerify('###########')
            ]
        )->assertStatus(200);
    }
    /**
     * 卡派出单清点成功
     *
     * @group TruckService
     */
    public function testUpdateWhenSortTruckTypeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'actual_count' => 0,
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'actual_count' => $this->faker->numberBetween(1, 1000),
                'event' => 'sort'
            ]
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertTrue($outbound->isState(TruckOutboundOrder::STATE_SORTED));
    }
    /**
     * 快递出单清点成功
     *
     * @group TruckService
     */
    public function testUpdateWhenSortExpressTypeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_EXPRESS,
            'actual_count' => 0,
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'actual_count' => $this->faker->numberBetween(1, 1000),
                'event' => 'sort'
            ]
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertTrue($outbound->isState(TruckOutboundOrder::STATE_SORTED));
    }
    /**
     * 暂存出单清点成功
     *
     * @group TruckService
     */
    public function testUpdateWhenSortHoldTypeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_HOLD,
            'actual_count' => 0,
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'actual_count' => $this->faker->numberBetween(1, 1000),
                'event' => 'sort'
            ]
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertTrue($outbound->isState(TruckOutboundOrder::STATE_PAUSED));
    }
    /**
     * 出单清点失败 - 入库时间未填写
     *
     * @group TruckService
     */
    public function testUpdateWhenSortWithNullActualShippingTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->actual_shipping_time = null;
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'sort']
        )->assertStatus(422)
            ->assertSeeText('\u5b9e\u9645\u5165\u5e93\u65f6\u95f4\u5c1a\u672a\u586b\u5199'); //实际入库时间尚未填写
    }
    /**
     * 出单清点失败 - 未填写实际数量
     *
     * @group TruckService
     */
    public function testUpdateWhenSortWithNullActualCountFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'actual_count' => 0,
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'sort']
        )->assertStatus(422)
            ->assertSeeText('\u5b9e\u9645\u6570\u91cf\u586b\u5199\u9519\u8bef'); //实际数量填写错误
    }
    /**
     * 出单清点失败 - 运费填写错误
     *
     * @group TruckService
     */
    public function testUpdateWhenSortWithWrongShippingFeeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'is_custom' => false
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $outbound->shipping_fee = -1;
        $outbound->save();
        $this->expectExceptionMessage("运费填写错误");
        $outbound->getShippingFee();
    }
    /**
     * 出单清点失败 - 自提费填写错误
     *
     * @group TruckService
     */
    public function testUpdateWhenSortWithWrongCustomFeeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'is_custom' => true
            ]
        );
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $outbound->custom_fee = -1;
        $outbound->save();
        $this->expectExceptionMessage("自提费填写错误");
        $outbound->getCustomFee();
    }
    /**
     * 出单清点失败 - 仓库入库时间未填写
     *
     * @group TruckService
     */
    public function testUpdateWhenSortWithNullShippingTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->actual_shipping_time = null;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SORT;
        $outbound->save();
        $this->expectExceptionMessage("实际入库时间尚未填写");
        $outbound->refresh();
        $outbound->runEvent('sort');
    }
    /**
     * 出单确认暂扣成功
     *
     * @group TruckService
     */
    public function testUpdateWhenConfirmPauseSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_REQUEST_PAUSE;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'confirm_pause']
        )->assertStatus(200);
    }
    /**
     * 出单确认暂扣失败 - 未填写入库时间
     *
     * @group TruckService
     */
    public function testUpdateWhenConfirmPauseWithNullActualShippingTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->actual_shipping_time = null;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_REQUEST_PAUSE;
        $outbound->save();
        $this->expectExceptionMessage("实际入库时间尚未填写");
        $outbound->refresh();
        $outbound->runEvent('confirm_pause');
    }
    /**
     * 出单确认暂扣失败 - 填写入库时间错误
     *
     * @group TruckService
     */
    public function testUpdateWhenConfirmPauseWithWrongActualShippingTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->actual_shipping_time = Carbon::now()->addHour();
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_REQUEST_PAUSE;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'confirm_pause']
        )->assertStatus(422)
            ->assertSeeText('\u5b9e\u9645\u5165\u5e93\u65f6\u95f4\u586b\u5199\u9519\u8bef'); //实际入库时间填写错误
    }
    /**
     * 出单准备发货成功
     *
     * @group TruckService
     */
    public function testUpdateWhenReadySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(200);
    }
    /**
     * 出单准备发货失败 - 未填写卡板数
     *
     * @group TruckService
     */
    public function testUpdateWhenReadyWithNullPalletCountFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_count' => null
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u586b\u5199\u5361\u677f\u6570'); //请填写卡板数
    }
    /**
     * 出单准备发货失败 - 未填写打托时间
     *
     * @group TruckService
     */
    public function testUpdateWhenReadyWithNullPalletTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_time' => null
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u586b\u5199\u6253\u6258\u65f6\u95f4'); //请填写打托时间
    }
    /**
     * 出单准备发货失败 - 填写打托时间错误
     *
     * @group TruckService
     */
    public function testUpdateWhenReadyWithWrongPalletTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_time' => null
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'event' => 'ready',
                'pallet_time' => Carbon::now()->subHour()
            ]
        )->assertStatus(422)
            ->assertSeeText('\u6253\u6258\u65f6\u95f4\u9700\u8981\u665a\u4e8e\u5f53\u524d\u65f6\u95f4'); //打托时间需要晚于当前时间
    }
    /**
     * 出单准备发货失败 - 未填写卡板尺寸
     *
     * @group TruckService
     */
    public function testUpdateWhenReadyWithNullPalletSizeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_size' => null
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u586b\u5199\u5361\u677f\u5c3a\u5bf8'); //请填写卡板尺寸
    }
    /**
     * 出单添加扣费项目成功
     *
     * @group TruckService
     */
    public function testUpdateWhenAddChargeItemSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $submit = [];
        foreach ($outbound->getDefaultChargeItems() as $item) {
            $item['amount'] = 1;
            $item['final_price'] = $item['price'];
            $submit[] = $item;
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['charge_table' => $submit]
        )->assertStatus(200);
    }
    /**
     * 入单出单扣费成功
     *
     * @group TruckService
     */
    public function testUpdateWhenInboundAndOutboundChargeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $inbound->runEvent('submit');
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckInboundOrder::class)->where('chargeable_id', $inbound->id)->count();
        // 至少包含入单的卸柜费，出单的运费
        $this->assertEquals($detailCount, 2);
    }
    /**
     * 入单出单扣费成功 - 跳过暂扣的出单
     *
     * @group TruckService
     */
    public function testUpdateWhenInboundAndOutboundChargeSkipPausedSuccess()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        factory(TruckOutboundOrder::class, 3)->create(
            ['inbound_id' => $inbound->id]
        );
        $inbound->runEvent('submit');
        $skip = true;
        foreach ($inbound->outboundOrders as $outbound) {
            factory(OrderAddress::class)->create(
                [
                'orderable_type' => TruckOutboundOrder::class,
                'orderable_id' => $outbound->id,
                'phone' => $this->faker->numerify('###########'),
                ]
            );
            if ($skip) { // 设置第一个出单为暂扣
                $outbound->state = TruckOutboundOrder::STATE_PAUSED;
                $outbound->save();
                $skip = false;
                continue;
            }
            $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
            $outbound->save();
            $this->adminSignIn()->patchJson(
                route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
                ['event' => 'finish']
            )->assertStatus(200);
        }
    }
    /**
     * 出单单独扣费成功
     *
     * @group TruckService
     */
    public function testUpdateWhenOutboundChargeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'email' => $this->faker->lexify('??????@example.com'),
            ]
        );
        $inbound->runEvent('submit');
        $inbound->state = TruckInboundOrder::STATE_FINISHED;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->outbound_type = TruckOutboundOrder::TYPE_EXPRESS;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckOutboundOrder::class)->where('chargeable_id', $outbound->id)->count();
        // 只包含出单的运费
        $this->assertEquals($detailCount, 1);
    }
    /**
     * 出单单独扣费成功 - 含仓储费
     *
     * @group TruckService
     */
    public function testUpdateWhenOutboundChargeWithStorageSuccess()
    {
        $storageDay = $this->faker()->numberBetween(8, 30);
        $palletCount = $this->faker()->numberBetween(1, 20);
        $shippingFee = $this->faker()->randomFloat(2, 1000, 2000);
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'email' => $this->faker->lexify('??????@example.com'),
            ]
        );
        $inbound->runEvent('submit');
        $inbound->state = TruckInboundOrder::STATE_FINISHED;
        $inbound->plan_shipping_time = Carbon::now()->subDays($storageDay + 1);
        $inbound->actual_shipping_time = Carbon::now()->subDays($storageDay);
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->paused_time = Carbon::now()->subDays($storageDay);
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'event' => 'finish',
                'shipping_fee' => $shippingFee,
                'charge_table' => [
                    [
                        'name' => $outbound->getStorageChargeName(),
                        'amount' => $palletCount,
                    ]
                ],
            ]
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckOutboundOrder::class)->where('chargeable_id', $outbound->id)->count();
        // 只包含出单的运费
        $this->assertEquals($detailCount, 2);
        // 扣费总金额
        $storageOriginFee = $outbound->getStorageOriginCharge();
        $calculatedPrice = round($shippingFee + $storageOriginFee * ($storageDay - TruckOutboundOrder::STORAGE_FREE_DAYS) * $palletCount, 2);
        $outbound->refresh();
        $this->assertEquals($outbound->getPrice(), $calculatedPrice);
    }
    /**
     * 出单完成失败 - 未填写运费
     *
     * @group TruckService
     */
    public function testUpdateWhenFinishWithNullShippingFeeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => false
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'email' => $this->faker->lexify('??????@example.com'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->shipping_fee = 0;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)->assertSeeText("\u8bf7\u586b\u5199\u8fd0\u8d39"); //请填写运费
    }
    /**
     * 出单完成失败 - 未填写自提费
     *
     * @group TruckService
     */
    public function testUpdateWhenFinishWithNullCustomFeeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'email' => $this->faker->lexify('??????@example.com'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_CONFIRMED_CUSTOM_PICK;
        $outbound->custom_fee = 0;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)->assertSeeText("\u8bf7\u586b\u5199\u81ea\u63d0\u8d39"); //请填写自提费
    }
    /**
     * 出单获取仓储费失败 - 仓库入库时间未填写
     *
     * @group TruckService
     */
    public function testUpdateWhenGetStorageWithNullShippingTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = $outbound->inboundOrder;
        $inbound->actual_shipping_time = null;
        $inbound->save();
        $this->expectExceptionMessage("实际入库时间尚未填写");
        $outbound->getStorage();
    }
    /**
     * 出单完成失败 - 送Amazon未填写FBA时间
     *
     * @group TruckService
     */
    public function testUpdateWhenFinishDestAmazonWithNullFbaTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'outbound_dest' => TruckOutboundOrder::DEST_AMAZON,
            'is_custom' => false,
            'plan_fba_time' => null,
            'actual_fba_time' => null
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u586b\u5199FBA\u65f6\u95f4'); //请填写FBA时间
    }
    /**
     * 出单完成失败 - 送Amazon未填写FBA时间
     *
     * @group TruckService
     */
    public function testUpdateWhenFinishDestPrivateWithNullFbaTimeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'outbound_dest' => TruckOutboundOrder::DEST_AMAZON,
            'is_custom' => false,
            'plan_fba_time' => null,
            'actual_fba_time' => null
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u586b\u5199FBA\u65f6\u95f4'); //请填写FBA时间
    }
    /**
     * 出单完成失败 - 卡车未填上传货物收据
     *
     * @group TruckService
     */
    public function testUpdateWhenFinishWithNullPodFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'proof_of_delivery' => null,
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u4e0a\u4f20\u8d27\u7269\u6536\u636e'); //请上传货物收据
    }
    /**
     * 出单完成失败 - 自提不能在等待发货状态完成
     *
     * @group TruckService
     */
    public function testUpdateWhenCustomFinishWithWrongStateFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
            ->assertSeeText('\u5f53\u524d\u81ea\u63d0\u8ba2\u5355\u4e0d\u80fd\u5b8c\u6210'); //当前自提订单不能完成
    }
    /**
     * 出单完成失败 - 非自提不能在等待发货状态完成
     *
     * @group TruckService
     */
    public function testUpdateWhenNonCustomFinishWithWrongStateFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => false,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_CONFIRMED_CUSTOM_PICK);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
            ->assertSeeText('\u5f53\u524d\u975e\u81ea\u63d0\u8ba2\u5355\u4e0d\u80fd\u5b8c\u6210'); //当前非自提订单不能完成
    }
    /**
     * 出单修改发货类型成功 - 等待发货退回已清点
     *
     * @group TruckService
     */
    public function testUpdateWhenChangeTypeAndReturnToSortedSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['outbound_type' => TruckOutboundOrder::TYPE_EXPRESS]
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertTrue($outbound->isState(TruckOutboundOrder::STATE_SORTED));
    }
    /**
     * 出单修改发货类型失败 - 不能修改为暂存类型
     *
     * @group TruckService
     */
    public function testUpdateWhenChangeTypeHoldFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['outbound_type' => TruckOutboundOrder::TYPE_HOLD]
        )->assertStatus(422)
        ->assertSeeText("\u6682\u5b58\u8d27\u7269\u9700\u8981\u7531CLIENT\u7533\u8bf7"); // 暂存货物需要由CLIENT申请
    }
    /**
     * 出单修改自提类型成功 - 清空自提费和运费
     *
     * @group TruckService
     */
    public function testUpdateWhenChangeIsCustomTypeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true,
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['is_custom' => false]
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertEquals(0, $outbound->shopping_fee);
        $this->assertEquals(0, $outbound->custom_fee);
    }
    /**
     * 出单修改自提类型失败 - 不能修改的状态
     *
     * @group TruckService
     */
    public function testUpdateWhenChangeIsCustomTypeFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true,
            ]
        );
        factory(OrderAddress::class)->create(
            [
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_CONFIRM_CUSTOM_PICK);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['is_custom' => false]
        )->assertStatus(422)->assertSeeText('\u4e0d\u80fd\u4fee\u6539\u81ea\u63d0\u7c7b\u578b'); // 不能修改自提类型
    }
    /**
     * 出单操作等待发货失败 - 暂存类型不能发货
     *
     * @group TruckService
     */
    public function testUpdateWhenTypeHoldReadyFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_HOLD,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_SORTED);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u9009\u62e9\u53d1\u8d27\u7c7b\u578b'); //请选择发货类型
    }
    /**
     * 出单操作确认暂存失败 - 非暂存类型
     *
     * @group TruckService
     */
    public function testUpdateWhenConfirmCustomPickFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => false,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_CONFIRM_CUSTOM_PICK);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'confirm_custom_pick']
        )->assertStatus(422)
            ->assertSeeText('\u975e\u81ea\u63d0\u4e0d\u80fd\u6267\u884c\u6b64\u4e8b\u4ef6'); //非自提不能执行此事件
    }
    /**
     * 出单操作确认暂存失败 - 未上传BOL
     *
     * @group TruckService
     */
    public function testUpdateWhenConfirmCustomPickWithNullBolFails()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_CONFIRM_CUSTOM_PICK);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'confirm_custom_pick']
        )->assertStatus(422)
            ->assertSeeText('\u8bf7\u4e0a\u4f20BOL'); //请上传BOL
    }
    /**
     * 出单操作确认暂存成功
     *
     * @group TruckService
     */
    public function testUpdateWhenConfirmCustomPickSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_CONFIRM_CUSTOM_PICK);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            [
                'bill_of_landing' => [$this->faker->word()],
                'event' => 'confirm_custom_pick'
            ]
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertTrue($outbound->isState(TruckOutboundOrder::STATE_CONFIRMED_CUSTOM_PICK));
    }
    /**
     * 出单操作驳回暂存成功
     *
     * @group TruckService
     */
    public function testUpdateWhenRejectCustomPickSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'is_custom' => true,
            ]
        );
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_CONFIRM_CUSTOM_PICK);
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'reject_custom_pick']
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertTrue($outbound->isState(TruckOutboundOrder::STATE_REJECTED_CUSTOM_PICK));
    }
    /**
     * 出单完成 - 快递类型自动填写交付时间，默认为提柜到仓第二天
     *
     * @group TruckService
     */
    public function testUpdateWhenExpressTypeFinishWithShippingTimeSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_EXPRESS,
            ]
        );
        $lastWeekDay = Carbon::now()->subDays(14);
        $inbound = $outbound->inboundOrder;
        $inbound->actual_shipping_time = $lastWeekDay->next(Carbon::MONDAY);
        $inbound->runEvent('submit');
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $outbound->checkChargeTable()->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertEquals($outbound->shipping_time, $lastWeekDay->next(Carbon::TUESDAY));
    }
    /**
     * 出单完成 - 快递类型自动填写交付时间，遇到周末顺延至下周一
     *
     * @group TruckService
     */
    public function testUpdateWhenExpressTypeFinishWithShippingTimeDelaySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create(
            [
            'outbound_type' => TruckOutboundOrder::TYPE_EXPRESS,
            ]
        );
        $lastWeekDay = Carbon::now()->subDays(14);
        $inbound = $outbound->inboundOrder;
        $inbound->actual_shipping_time = $lastWeekDay->next(Carbon::FRIDAY);
        $inbound->runEvent('submit');
        $outbound->changeState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP);
        $outbound->checkChargeTable()->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order' => $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        $outbound->refresh();
        $this->assertEquals($outbound->shipping_time, $lastWeekDay->next(Carbon::MONDAY));
    }
}

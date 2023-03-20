<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use App\ChargeDetail;
use App\OrderAddress;
use Tests\FeatureTestCase;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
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
     * 出单获取详情成功
     */
    public function test_outbound_show_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $this->adminSignIn()->get(
            route("admin.truck.outbound-orders.show", ['outbound_order'=> $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单获取列表-成功
     */
    public function test_outbound_list_success()
    {
        $this->adminSignIn()->get(
            route("admin.truck.outbound-orders.index"),
        )->assertStatus(200);
    }
    /**
     * 出单作废成功
     */
    public function test_outbound_destroy_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement([
            TruckOUtboundOrder::STATE_DRAFT,
            TruckOutboundOrder::STATE_PAUSED,
            TruckOutboundOrder::STATE_REQUEST_PAUSE,
            TruckOutboundOrder::STATE_SORTED,
            TruckOutboundOrder::STATE_WAITING,
            TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
        ]);
        $outbound->save();
        $this->adminSignIn()->deleteJson(
            route("admin.truck.outbound-orders.destroy", ['outbound_order'=> $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 出单作废失败 - 已完成或未扣费
     */
    public function test_outbound_destroy_wrong_state_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $outbound->state = $this->faker->randomElement([
            TruckOutboundOrder::STATE_UNCHARGED,
            TruckOutboundOrder::STATE_FINISHED,
        ]);
        $outbound->save();
        $this->adminSignIn()->deleteJson(
            route("admin.truck.outbound-orders.destroy", ['outbound_order'=> $outbound->id])
        )->assertStatus(422);
    }
    /**
     * 出单清点成功
     */
    public function test_outbound_sort_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'sort']
        )->assertStatus(200);
    }
    /**
     * 出单清点失败 - 入库时间未填写
     */
    public function test_outbound_sort_with_null_actual_shipping_time_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $inbound->actual_shipping_time = null;
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'sort']
        )->assertStatus(422)
        ->assertSeeText('\u5b9e\u9645\u5165\u5e93\u65f6\u95f4\u5c1a\u672a\u586b\u5199'); //实际入库时间尚未填写
    }
    /**
     * 出单清点失败 - 仓库操作费未填写
     */
    public function test_outbound_sort_with_null_manipulate_fee_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $inbound->manipulate_fee = 0;
        $inbound->runEvent('submit');
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'sort']
        )->assertStatus(422)
        ->assertSeeText('\u4ed3\u5e93\u64cd\u4f5c\u8d39\u5c1a\u672a\u586b\u5199'); //仓库操作费尚未填写
    }
    /**
     * 出单确认暂扣成功
     */
    public function test_outbound_confirm_pause_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_REQUEST_PAUSE;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'confirm_pause']
        )->assertStatus(200);
    }
    /**
     * 出单确认暂扣失败 - 未填写入库时间
     */
    public function test_outbound_confirm_pause_with_null_actual_shipping_time_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $inbound->actual_shipping_time = null;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_REQUEST_PAUSE;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'confirm_pause']
        )->assertStatus(422)
        ->assertSeeText('\u5b9e\u9645\u5165\u5e93\u65f6\u95f4\u5c1a\u672a\u586b\u5199'); //实际入库时间尚未填写
    }
    /**
     * 出单准备发货成功
     */
    public function test_outbound_ready_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(200);
    }
    /**
     * 出单准备发货失败 - 未填写卡板数
     */
    public function test_outbound_ready_with_null_pallet_count_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create([
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_count' => null
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
        ->assertSeeText('\u8bf7\u586b\u5199\u5361\u677f\u6570'); //请填写卡板数
    }
    /**
     * 出单准备发货失败 - 未填写打托时间
     */
    public function test_outbound_ready_with_null_pallet_time_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create([
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_time' => null
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
        ->assertSeeText('\u8bf7\u586b\u5199\u6253\u6258\u65f6\u95f4'); //请填写打托时间
    }
    /**
     * 出单准备发货失败 - 未填写卡板尺寸
     */
    public function test_outbound_ready_with_null_pallet_size_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create([
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'pallet_size' => null
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_SORTED;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'ready']
        )->assertStatus(422)
        ->assertSeeText('\u8bf7\u586b\u5199\u5361\u677f\u5c3a\u5bf8'); //请填写卡板尺寸
    }
    /**
     * 入单出单扣费成功
     */
    public function test_inbound_and_outbound_charge_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $inbound->state = TruckInboundOrder::STATE_PROCESSING;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckInboundOrder::class)->where('chargeable_id', $inbound->id)->count();
        // 至少包含入单的卸柜费，出单的运费
        $this->assertEquals($detailCount, 2);
    }
    /**
     * 出单单独扣费成功
     */
    public function test_outbound_charge_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'email' => $this->faker->lexify('??????@example.com'),
        ]);
        $inbound->state = TruckInboundOrder::STATE_FINISHED;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckOutboundOrder::class)->where('chargeable_id', $outbound->id)->count();
        // 只包含出单的运费
        $this->assertEquals($detailCount, 1);
    }
    /**
     * 出单单独扣费成功 - 含仓储费
     */
    public function test_outbound_charge_with_storage_success()
    {
        $storageDay = $this->faker()->numberBetween(8, 30);
        $palletCount = $this->faker()->numberBetween(1, 20);
        $shippingFee = $this->faker()->randomFloat(2, 1000, 2000);
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'email' => $this->faker->lexify('??????@example.com'),
        ]);
        $inbound->state = TruckInboundOrder::STATE_FINISHED;
        $inbound->plan_shipping_time = Carbon::now()->subDays($storageDay + 1);
        $inbound->actual_shipping_time = Carbon::now()->subDays($storageDay);
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->paused_time = Carbon::now()->subDays($storageDay);
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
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
     * 出单完成失败 - 送Amazon未填写FBA时间
     */
    public function test_outbound_finish_with_null_fba_time_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create([
            'outbound_dest' => TruckOutboundOrder::DEST_AMAZON,
            'plan_fba_time' => null,
            'actual_fba_time' => null
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText('\u8bf7\u586b\u5199FBA\u65f6\u95f4'); //请填写FBA时间
    }
    /**
     * 出单完成失败 - 卡车未填上传货物收据
     */
    public function test_outbound_finish_with_null_pod_fail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create([
            'outbound_type' => TruckOutboundOrder::TYPE_TRUCK,
            'proof_of_delivery' => null,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText('\u8bf7\u4e0a\u4f20\u8d27\u7269\u6536\u636e'); //请上传货物收据
    }
}

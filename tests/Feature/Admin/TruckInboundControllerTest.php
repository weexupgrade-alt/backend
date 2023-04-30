<?php

namespace Tests\Feature\Admin;

use App\Exceptions\LogicException;
use Carbon\Carbon;
use App\OrderAddress;
use Tests\FeatureTestCase;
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
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => []
        ]);
    }
    /**
     * 更新入库时间，卸柜费成功
     * @group TruckService
     */
    public function testUpdateShippingTimeSuccess()
    {
        $inbound = factory(TruckInboundOrder::class)->create([
            'unloading_fee' => 0,
            'plan_shipping_time' => null,
            'actual_shipping_time' => null,
        ]);
        $this->adminSignIn()->patchJson(
            route("admin.truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'unloading_fee' => $this->faker->randomFloat(2, 1, 10000),
                'plan_shipping_time' => Carbon::now()->subHour(),
                'actual_shipping_time' => Carbon::now(),
            ]
        )->assertStatus(200);
    }
    /**
     * 更新入库时间失败-计划时间晚于实际时间
     * @group TruckService
     */
    public function testUpdateShippingTimeFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create([
            'unloading_fee' => 0,
            'plan_shipping_time' => null,
            'actual_shipping_time' => null,
        ]);
        $this->adminSignIn()->patchJson(
            route("admin.truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'unloading_fee' => $this->faker->randomFloat(2, 1, 10000),
                'plan_shipping_time' => Carbon::now()->addHour(),
                'actual_shipping_time' => Carbon::now(),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u6216\u5728\u8fd9\u4e4b\u540e\u7684\u4e00\u4e2a\u65e5\u671f'); // 或在这之后的一个日期
    }
    /**
     * 更新入单失败-卸柜费错误
     * @group TruckService
     */
    public function testUpdateShippingManipulateFeeFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create([
            'unloading_fee' => 0,
            'plan_shipping_time' => null,
            'actual_shipping_time' => null,
        ]);
        $this->adminSignIn()->patchJson(
            route("admin.truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'unloading_fee' => $this->faker->randomElement([-1, 100001]),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u5378\u67dc\u8d39\u8f93\u5165\u4e0d\u6b63\u786e'); // 卸柜费输入不正确
    }
    /**
     * 查看入单详情 - 成功
     * @group TruckService
     */
    public function testInboundShowSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $this->adminSignIn()->get(
            route("admin.truck.inbound-orders.show", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 查看入单列表 - 成功
     * @group TruckService
     * @group TruckService
     */
    public function test_inbound_list_success()
    {
        $this->adminSignIn()->get(
            route("admin.truck.inbound-orders.index"),
        )->assertStatus(200);
    }
    /**
     * 作废入单 - 成功
     * @group TruckService
     */
    public function testInboundDestroySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        $inbound->state = $this->faker->randomElement([
            TruckInboundOrder::STATE_DRAFT,
            TruckInboundOrder::STATE_SUBMITTED,
            TruckInboundOrder::STATE_PROCESSING,
        ]);
        $inbound->save();
        $this->adminSignIn()->deleteJson(
            route("admin.truck.inbound-orders.destroy", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 作废入单失败- 已完成或未扣费
     * @group TruckService
     */
    public function testInboundDestroyWithWrongStateFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        $inbound->state = $this->faker->randomElement([
            TruckInboundOrder::STATE_FINISHED,
            TruckInboundOrder::STATE_UNCHARGED
        ]);
        $inbound->save();
        $this->adminSignIn()->deleteJson(
            route("admin.truck.inbound-orders.destroy", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(422)
        ->assertSeeText("\u5e93\u5185\u64cd\u4f5c\u5355\u5df2\u5b8c\u6210\u6216\u672a\u6263\u8d39\u4e0d\u80fd\u4f5c\u5e9f"); // 库内操作单已完成或未扣费不能作废;
    }
    /**
     * 入单获取卸柜费失败
     * @group TruckService
     */
    public function testInboundGetManipulateChargeItemFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $this->expectExceptionMessage("卸柜费不能为空");
        $inbound->unloading_fee = 0;
        $inbound->getUnloadingChargeItem();
    }
    /**
     * 入单获取卸柜费失败
     * @group TruckService
     */
    public function testInboundGetChargeTableFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = $outbound->inboundOrder;
        $this->expectException(LogicException::class);
        $inbound->getChargeTable();
    }
    /**
     * 所有出单完成后，入单完成
     * @group TruckService
     */
    public function testInboundFinishAfterAllOutboundFinishedSuccess()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        factory(TruckOutboundOrder::class)->create([
            'inbound_id' => $inbound->id
        ]);
        factory(TruckOutboundOrder::class)->create([
            'inbound_id' => $inbound->id
        ]);
        $inbound->state = TruckInboundOrder::STATE_SUBMITTED;
        $inbound->save();
        foreach ($inbound->outboundOrders as $outbound) {
            factory(OrderAddress::class)->create([
                'orderable_type' => TruckOutboundOrder::class,
                'orderable_id' => $outbound->id,
                'phone' => $this->faker->numerify('###########'),
            ]);
            $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
            $outbound->checkChargeTable()->save();
            $outbound->runEvent('finish');
        }
        $inbound->refresh();
        $this->assertEquals($inbound->currentState(), TruckInboundOrder::STATE_FINISHED);
    }
}

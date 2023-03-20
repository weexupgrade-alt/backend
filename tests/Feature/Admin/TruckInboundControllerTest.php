<?php

namespace Tests\Feature\Admin;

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
        $this->mockUserPanel([]);
    }
    /**
     * 更新入库时间，仓库操作费成功
     */
    public function test_update_shipping_time_success()
    {
        $inbound = factory(TruckInboundOrder::class)->create([
            'manipulate_fee' => 0,
            'plan_shipping_time' => null,
            'actual_shipping_time' => null,
        ]);
        $this->adminSignIn()->patchJson(
            route("admin.truck.inbound-orders.update", ['inbound_order'=> $inbound->id]),
            [
                'manipulate_fee' => $this->faker->randomFloat(2, 1, 10000),
                'plan_shipping_time' => Carbon::now()->subHour(),
                'actual_shipping_time' => Carbon::now(),
            ]
        )->assertStatus(200);
    }
    /**
     * 更新入库时间失败-计划时间晚于实际时间
     */
    public function test_update_shipping_time_fail()
    {
        $inbound = factory(TruckInboundOrder::class)->create([
            'manipulate_fee' => 0,
            'plan_shipping_time' => null,
            'actual_shipping_time' => null,
        ]);
        $this->adminSignIn()->patchJson(
            route("admin.truck.inbound-orders.update", ['inbound_order'=> $inbound->id]),
            [
                'manipulate_fee' => $this->faker->randomFloat(2, 1, 10000),
                'plan_shipping_time' => Carbon::now()->addHour(),
                'actual_shipping_time' => Carbon::now(),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u6216\u5728\u8fd9\u4e4b\u540e\u7684\u4e00\u4e2a\u65e5\u671f'); // 或在这之后的一个日期
    }
    /**
     * 更新入单失败-仓库操作费错误
     */
    public function test_update_shipping_manipulate_fee_fail()
    {
        $inbound = factory(TruckInboundOrder::class)->create([
            'manipulate_fee' => 0,
            'plan_shipping_time' => null,
            'actual_shipping_time' => null,
        ]);
        $this->adminSignIn()->patchJson(
            route("admin.truck.inbound-orders.update", ['inbound_order'=> $inbound->id]),
            [
                'manipulate_fee' => $this->faker->randomElement([-1, 100001]),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u4ed3\u5e93\u64cd\u4f5c\u8d39\u8f93\u5165\u4e0d\u6b63\u786e'); // 仓库操作费输入不正确
    }
    /**
     * 查看入单详情 - 成功
     */
    public function test_inbound_show_success()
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
     */
    public function test_inbound_list_success()
    {
        $this->adminSignIn()->get(
            route("admin.truck.inbound-orders.index"),
        )->assertStatus(200);
    }
    /**
     * 作废入单 - 成功
     */
    public function test_inbound_destroy_success()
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
     */
    public function test_inbound_destroy_with_wrong_state_fail()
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
}

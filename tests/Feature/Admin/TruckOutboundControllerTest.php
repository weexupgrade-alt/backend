<?php

namespace Tests\Feature\Admin;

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
     * 入单出单扣费成功
     */
    public function test_inbound_and_outbound_charge_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => '13888888888',
        ]);
        $inbound->state = TruckInboundOrder::STATE_PROCESSING;
        $inbound->save();
        $outbound->state = TruckOutboundOrder::STATE_WAITING_FOR_SHIP;
        $outbound->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.outbound-orders.update", ['outbound_order'=> $outbound['id']]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detail_count = ChargeDetail::where('chargeable_type', TruckInboundOrder::class)->where('chargeable_id', $inbound->id)->count();
        // 至少包含入单的卸柜费，出单的运费
        $this->assertEquals($detail_count, 2);
        // 入单完成
        $inbound = TruckInboundOrder::find($inbound->id);
        $this->assertEquals($inbound->currentState(), TruckInboundOrder::STATE_FINISHED);
        // 出单完成
        $outbound = TruckOutboundOrder::find($outbound->id);
        $this->assertEquals($outbound->currentState(), TruckOutboundOrder::STATE_FINISHED);
    }
}

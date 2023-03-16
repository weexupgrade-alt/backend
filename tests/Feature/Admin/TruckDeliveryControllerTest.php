<?php

namespace Tests\Feature\Admin;

use App\ChargeDetail;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\TruckDeliveryOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckDeliveryControllerTest extends FeatureTestCase
{
    use WithFaker;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }
    /**
     * 送货单扣费成功
     */
    public function test_delivery_charge_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = TruckDeliveryOrder::STATE_RETURNED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detail_count = ChargeDetail::where('chargeable_type', TruckDeliveryOrder::class)->where('chargeable_id', $delivery->id)->count();
        // 送货单至少会有运费和车架费两项收费
        $this->assertEquals($detail_count, 2);
        // 送货单完成状态
        $delivery = TruckDeliveryOrder::find($delivery->id);
        $this->assertEquals($delivery->currentState(), TruckDeliveryOrder::STATE_FINISHED);
    }
}

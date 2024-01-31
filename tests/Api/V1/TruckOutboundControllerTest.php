<?php

namespace Tests\Http\Controllers\Api\V1;

use App\User;
use Carbon\Carbon;
use App\Warehouse;
use Tests\FeatureTestCase;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckOutboundControllerTest extends FeatureTestCase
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
     * 出单获取详情成功
     * @group TruckService
     */
    public function testShowOutboundSuccess()
    {
        $user = $this->user;
        $outbound = factory(TruckOutboundOrder::class)->create(['user_id' => $user->id]);

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v1.truckOutboundOrderShow", ['id' => $outbound->id])
        )->assertStatus(200);
    }
    /**
     * 用户未开通卡车业务
     * @group TruckService
     */
    public function testUserWithNullTruckServiceFail()
    {
        $user = $this->user;
        $user->can_use_truck_service = false;
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v1.truckOutboundOrderShow", ['id' => $this->faker->randomNumber()])
        )->assertStatus(400)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}

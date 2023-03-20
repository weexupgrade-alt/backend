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
        $this->mockUserPanel([]);
    }

    /**
     * 出单获取详情成功
     */
    public function test_show_outbound_success()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $user = User::find($outbound->user_id);
        $user->api_token = str_random(10);
        $user->save();

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v1.truckOutboundOrderShow", ['id' => $outbound->id])
        )->assertStatus(200);
    }
}

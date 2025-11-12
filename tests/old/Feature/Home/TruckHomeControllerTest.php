<?php

namespace Tests\Http\Controllers\Home;

use App\Models\TruckQueryOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class TruckHomeControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ], [
            'getTruckChargesWithDefault' => []
        ]);
    }
    /**
     * 查看用户是否有卡车服务
     * @group TruckService
     */
    public function testHomeIndexSuccess()
    {
        $user = User::find(80000);
        $this->signIn($user)->get(
            route("truck.index"),
        )->assertStatus(200);
    }
    /**
     * 查看用户是否有卡车服务
     * @group TruckService
     */
    public function testHomeIndexWithNonTruckServiceFail()
    {
        $user = User::find(80000);
        $user->can_use_truck_service = false;
        $user->save();
        $this->signIn($user)->get(
            route("truck.index"),
        )->assertStatus(422);
    }
    /**
     * 查看默认码头
     * @group TruckService
     */
    public function testHomePiersSuccess()
    {
        $user = User::find(80000);
        $this->signIn($user)->get(
            route("truck.piers"),
        )->assertStatus(200);
    }
    /**
     * 查看自定义码头
     * @group TruckService
     */
    public function testHomeCustomPiersSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $res = $this->signIn($query->user)->get(
            route("truck.piers", ['queryId' => $query->id]),
        )->assertStatus(200)->decodeResponseJson();
        $this->assertContains($query->dock, $res['data']);
    }
    /**
     * 查看自定义码头
     * @group TruckService
     */
    public function testHomeCustomNullPiersSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create(['dock' => null]);
        $res = $this->signIn($query->user)->get(
            route("truck.piers", ['queryId' => $query->id]),
        )->assertStatus(200)->decodeResponseJson();
        $this->assertCount(count(config('truck_dock_pier')), $res['data']);
    }
    /**
     * 搜索PostalCode
     * @group TruckService
     */
    public function testHomePostalCode()
    {
        $user = User::find(80000);
        $this->signIn($user)->get(
            route("truck.geocode"),
        )->assertStatus(200);
    }
}

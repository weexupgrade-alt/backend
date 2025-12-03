<?php

namespace Tests\old\Api\V3;

use App\Models\TruckOutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        $this->user->can_use_truck_service = true;
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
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
        ])->json(
            'GET',
            'api/v3/trucks/outbound-orders/' . $outbound->id,
            ['erpName' => 'Other']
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
            'api/v3/trucks/outbound-orders/' . $this->faker->randomNumber()
        )->assertStatus(422)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}
// @codingStandardsIgnoreEnd

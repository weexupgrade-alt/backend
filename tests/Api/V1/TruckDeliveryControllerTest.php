<?php

namespace Tests\Http\Controllers\Api\V1;

use App\User;
use Carbon\Carbon;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use App\Models\TruckQueryOrder;
use App\Models\TruckDeliveryOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckDeliveryControllerTest extends FeatureTestCase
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
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }
    /**
     * 送货单创建成功
     * @group TruckService
     */
    public function testCreateDeliverySuccess()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $this->user->id,
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route("api.v1.truckDeliveryOrderStore"),
            [
                'delivery_sn' => $this->faker->numerify('TD8###########'),
                'query_id' => $query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrived_at' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
    /**
     * 送货单创建失败 - 非法输入
     * @group TruckService
     */
    public function testCreateDeliveryWithInvalidInputFail()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $this->user->id,
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $param = [
            'query_id' => $query->id,
            'email' => $this->faker->lexify('??????@example.com'),
            'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'arrived_at' => Carbon::now()->format('Y-m-d'),
        ];
        $invalid = [
            'query_id' => $this->faker->numerify('###########'),
            'email' => $this->faker->word(),
            'container_number' => $this->faker->word(),
            'arrived_at' => $this->faker->word(),
        ];
        foreach ($invalid as $key => $value) {
            $tmp = $param;
            $tmp[$key] = $value;
            $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->postJson(
                route("api.v1.truckDeliveryOrderStore"),
                $tmp
            )->assertStatus(400);
        }
    }
    /**
     * 送货单列表查询
     * @group TruckService
     */
    public function testDeliveryListSuccess()
    {
        $params = [
           'state' => $this->faker->randomElement([
                TruckDeliveryOrder::STATE_DRAFT,
                TruckDeliveryOrder::STATE_SUBMITTED,
                TruckDeliveryOrder::STATE_APPOINTED,
                TruckDeliveryOrder::STATE_LOADED,
                TruckDeliveryOrder::STATE_DELIVERED,
                TruckDeliveryOrder::STATE_UNLOADED,
                TruckDeliveryOrder::STATE_RETURNED,
                TruckDeliveryOrder::STATE_FINISHED,
                TruckDeliveryOrder::STATE_UNCHARGED,
            ]),
            'delivery_sn' => $this->faker()->numerify('TD8###########'),
            'container_numbser' => $this->faker()->regexify('[A-Z]{4}\d{7}'),
            'arrived_at_range' => Carbon::now()->format('Y-m-d') . ' - ' . Carbon::now()->addDay()->format('Y-m-d'),
        ];
        foreach ($params as $key => $value) {
            $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->get(
                route("api.v1.truckDeliveryOrderIndex", [$key => $value])
            )->assertStatus(200);
        }
    }
    /**
     * 用户未开通卡车业务
     * @group TruckService
     */
    public function testUserWithNullTruckServiceFail()
    {
        $user = factory(User::class)->create();
        $user->api_token = str_random(10);
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v1.truckDeliveryOrderIndex")
        )->assertStatus(400)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}

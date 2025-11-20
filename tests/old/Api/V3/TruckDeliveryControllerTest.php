<?php

namespace Tests\old\Api\V3;

use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        $this->user->can_use_truck_service = true;
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
    }
    /**
     * 送货单创建成功
     * @group TruckServiceV3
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
            route("api.v3.trucks.deliveries.store"),
            [
                'erpName' => 'Other',
                'deliverySn' => $this->faker->numerify('TD8###########'),
                'queryId' => $query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
    /**
     * 送货单创建失败 - 非法输入
     * @group TruckServiceV3
     */
    public function testCreateDeliveryWithInvalidInputFail()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $this->user->id,
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $param = [
            'queryId' => $query->id,
            'email' => $this->faker->lexify('??????@example.com'),
            'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'arrivedAt' => Carbon::now()->format('Y-m-d'),
        ];
        $invalid = [
            'queryId' => $this->faker->numerify('###########'),
            'email' => $this->faker->word(),
            'containerNumber' => $this->faker->word(),
            'arrivedAt' => $this->faker->word(),
        ];
        foreach ($invalid as $key => $value) {
            $tmp = $param;
            $tmp[$key] = $value;
            $tmp['erpName'] = 'Other';
            $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->postJson(
                route("api.v3.trucks.deliveries.store"),
                $tmp
            )->assertStatus(422);
        }
    }
    /**
     * 送货单列表查询
     * @group TruckServiceV333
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
            'deliverySn' => $this->faker()->numerify('TD8###########'),
            'containerSumbser' => $this->faker()->regexify('[A-Z]{4}\d{7}'),
            'arrivedAtRange' => Carbon::now()->format('Y-m-d') . ' - ' . Carbon::now()->addDay()->format('Y-m-d'),
        ];
        foreach ($params as $key => $value) {
            $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json(
                'GET',
                route("api.v3.trucks.deliveries.index", [$key => $value, 'erpName' => 'Other'])
            )->assertStatus(200);
        }
    }

    /**
     * @group TruckService
     * 查看入单列表 limit 不能超过 100
     */
    public function testDeliveryLimit()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json(
            'GET',
            route("api.v3.trucks.deliveries.index"),
            ['erpName' => 'Other', 'limit' => 101]
        );
        $response->assertStatus(422);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('limit参数最大值为100', $responseData['message']);
    }

    /**
     * 用户未开通卡车业务
     * @group TruckServiceV32
     */
    public function testUserWithNullTruckServiceFail()
    {
        $user = $this->user;
        $user->can_use_truck_service = false;
        $user->save();
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->api_token
        ])->get(
            route("api.v3.trucks.deliveries.index")
        )->assertStatus(422)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}
// @codingStandardsIgnoreEnd

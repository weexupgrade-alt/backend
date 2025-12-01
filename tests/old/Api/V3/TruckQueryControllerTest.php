<?php

namespace Tests\old\Api\V3;

use App\Models\TruckQueryOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class TruckQueryControllerTest extends FeatureTestCase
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
     * 询价单创建成功
     * @group TruckService
     */
    public function testCreateQuerySuccess()
    {
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route("api.v3.trucks.queries.store"),
            [
                'erpName' => 'Other',
                'dock' => 'Los Angeles/Long Beach',
                'country' => $this->faker->randomElement(['US','CA','DE']),
                'state' => $this->faker->regexify('[A-Z]{2}'),
                'city' => $this->faker->word(),
                'zipcode' => $this->faker->numerify('#####'),
                'address' => $this->faker->word(),
                'containerStandard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ','Other']),
                'standardRemark' => $this->faker->sentence(),
                'isDangerous' => $this->faker->boolean(),
                'liveOrDrop' => $this->faker->randomElement(['live','drop']),
                'weight' => $this->faker->randomFloat(2, 1000, 30000),
                'entryCount' => 1,
                'predictedDeliveryStart' => $this->faker->dateTimeBetween('today', '+4 weeks')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
//    /**
//     * 询价单创建失败-非法输入
//     * @group TruckService
//     */
//    public function testCreateQueryFail()
//    {
//        $param = [
//            'dock' => 'Los Angeles/Long Beach',
//            'country' => $this->faker->randomElement(['US','CA','DE']),
//            'state' => $this->faker->regexify('[A-Z]{2}'),
//            'city' => $this->faker->word(),
//            'zipcode' => $this->faker->numerify('#####'),
//            'address' => $this->faker->word(),
//            'container_standard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ','Other']),
//            'standard_remark' => $this->faker->sentence(),
//            'is_dangerous' => $this->faker->boolean(),
//            'live_or_drop' => $this->faker->randomElement(['live','drop']),
//            'weight' => $this->faker->randomFloat(2, 1000, 30000),
//            'entry_count' => 2,
//            'predicted_delivery_start' => $this->faker->dateTimeBetween('today', '+4 weeks')->format('Y-m-d'),
//        ];
//
//        $invalid = [
//            'dock' => $this->faker->text(300),
//            'country' => $this->faker->regexify('[A-Z]{3}'),
//            'state' => $this->faker->regexify('[A-Z]{3}'),
//            'zipcode' => $this->faker->numerify('###########'),
//            'container_standard' => $this->faker->word(),
//            'is_dangerous' => $this->faker->word(),
//            'live_or_drop' => $this->faker->word(),
//            'weight' => $this->faker->numberBetween(-100, 999),
//            'entry_count' => $this->faker->numberBetween(-100, -1),
//        ];
//
//        foreach ($invalid as $key => $value) {
//            $tmp = $param;
//            $tmp[$key] = $value;
//            $tmp['erpName'] = 'Other';
//            $this->withHeaders([
//                'Authorization' => 'Bearer ' . $this->user->api_token
//            ])->postJson(
//                route("api.v3.trucks.queries.store"),
//                $tmp
//            )->assertStatus(422);
//        }
//    }
    /**
     * 询价单提交成功 - 自动回复
     * @group TruckService
     */
    public function testSubmitQuerySuccess()
    {
        $query = factory(TruckQueryOrder::class)->create(
            [
                'userId' => $this->user->id,
                'dock' => 'Los Angeles/Long Beach',
                'zipcode' => $this->faker->randomElement(array_keys(config('truck_drayage_auto_respond'))),
                'containerStandard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ'])
            ]
        );
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json(
            'PUT',
            'api/v3/trucks/submit-query/' . $query->id,
            ['erpName' => 'Other']
        )->assertStatus(200);
        $query->refresh();
        $this->assertEquals($query->currentState(), TruckQueryOrder::STATE_AUTO_RESPONSED);
    }
    /**
     * 询价单提交失败 - 未找到询价单
     * @group TruckService356
     */
    public function testSubmitQueryWithWrongQuerySNFail()
    {
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json(
            'PUT',
            'api/v3/trucks/submit-query/' . $this->faker->numerify('TQ8###########'),
            ['erpName' => 'Other']
        )->assertStatus(422)
        ->assertSeeText('\u6ca1\u6709\u627e\u5230\u8fd9\u4e2a\u8ba2\u5355');  // 没有找到这个订单
    }
//    /**
//     * 询价单提交失败 - 已提交过
//     * @group TruckService2
//     */
//    public function testSubmitQueryWithSubmittedQueryFail()
//    {
//        $query = factory(TruckQueryOrder::class)->create(['userId' => $this->user->id]);
//        $user = $this->user;
//        $user->save();
//        $query->changeState(TruckQueryOrder::STATE_QUERING);
//        $this->withHeaders([
//            'Authorization' => 'Bearer ' . $user->api_token
//        ])->json(
//            'PUT',
//            'api/v3/trucks/submit-query/' . 123,
//            ['erpName' => 'Other']
//        )->assertStatus(422)
//        ->assertSeeText('\u8be2\u4ef7\u5355\u5df2\u7ecf\u63d0\u4ea4\u8fc7');  // 询价单已经提交过
//    }
    /**
     * 询价单列表查询
     * @group TruckService
     */
    public function testQueryWithParamsSuccess()
    {
        $params = [
            'status' => $this->faker->randomElement([
                TruckQueryOrder::STATE_DRAFT,
                TruckQueryOrder::STATE_QUERING,
                TruckQueryOrder::STATE_ANSWERED,
                TruckQueryOrder::STATE_AUTO_RESPONSED,
                TruckQueryOrder::STATE_USED,
                TruckQueryOrder::STATE_OUTDATED,
            ]),
            'query_sn' => $this->faker->numerify('TQ8###########'),
            'live_or_drop' => $this->faker->randomElement(['live','drop']),
            'predicted_delivery_start' => $this->faker->dateTimeThisMonth()->format('Y-m-d'),
            'predicted_delivery_end' => $this->faker->dateTimeThisMonth()->format('Y-m-d'),
        ];
        foreach ($params as $key => $value) {
            $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json(
                'GET',
                route("api.v3.trucks.queries.index"),
                [$key => $value, 'erpName' => 'Other']
            )->assertStatus(200);
        }
    }

    /**
     * @group TruckService
     * 查看入单列表 limit 不能超过 100
     */
    public function testQueryWithParamsLimit()
    {
        $response =  $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json(
            'GET',
            route("api.v3.trucks.queries.index"),
            ['erpName' => 'Other' , 'limit' => 101]
        );
        $response->assertStatus(422);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('limit参数最大值为100', $responseData['message']);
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
            route("api.v3.trucks.queries.index", ['query_sn' => 'abc'])
        )->assertStatus(422)
        ->assertSeeText("\u5c1a\u672a\u5f00\u901a\u5361\u8f66\u670d\u52a1"); //尚未开通卡车服务
    }
}
// @codingStandardsIgnoreEnd

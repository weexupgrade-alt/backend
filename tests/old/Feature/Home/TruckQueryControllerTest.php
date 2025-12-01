<?php

namespace Tests\Feature\Home;

use App\Models\TruckQueryOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

class TruckQueryControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => [
                'return' =>  $this->getTruckDeliveryChargesMockData()
            ]
        ]);
    }
    /**
     * 询价单创建成功
     * @group TruckService
     */
    public function testCreateQuerySuccess()
    {
        $user = User::find(80000);
        $this->signIn($user)->postJson(
            route("truck.queries.store"),
            [
                'dock' => 'Los Angeles/Long Beach',
                'country' => $this->faker->randomElement(['US','CA','DE']),
                'state' => $this->faker->regexify('[A-Z]{2}'),
                'city' => $this->faker->word(),
                'zipcode' => $this->faker->numerify('#####'),
                'address' => $this->faker->word(),
                'containerStandard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ','Other']),
                'standard_remark' => $this->faker->sentence(),
                'isDangerous' => $this->faker->boolean(),
                'liveOrDrop' => $this->faker->randomElement(['live','drop']),
                'weight' => $this->faker->randomFloat(2, 1000, 30000),
                'entryCount' => $this->faker->randomDigitNot(0),
                'predictedDeliveryStart' => $this->faker->dateTimeBetween('today', '+4 weeks')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
    /**
     * 询价单创建失败-非法输入
     * @group TruckService
     */
    public function testCreateQueryFail()
    {
        $param = [
            'dock' => $this->faker->word(),
            'country' => $this->faker->randomElement(['US','CA','DE']),
            'state' => $this->faker->regexify('[A-Z]{2}'),
            'city' => $this->faker->word(),
            'zipcode' => $this->faker->numerify('#####'),
            'address' => $this->faker->word(),
            'containerStandard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ','Other']),
            'standard_remark' => $this->faker->sentence(),
            'isDangerous' => $this->faker->boolean(),
            'liveOrDrop' => $this->faker->randomElement(['live','drop']),
            'weight' => $this->faker->randomFloat(2, 1000, 30000),
            'entryCount' => $this->faker->randomDigitNot(0),
            'predictedDeliveryStart' => $this->faker->dateTimeBetween('today', '+4 weeks')->format('Y-m-d'),
        ];
        $invalid = [
            'dock' => $this->faker->text(300),
            'country' => $this->faker->regexify('[A-Z]{3}'),
            'state' => $this->faker->regexify('[A-Z]{3}'),
            'zipcode' => $this->faker->numerify('###########'),
            'containerStandard' => $this->faker->word(),
            'isDangerous' => $this->faker->word(),
            'liveOrDrop' => $this->faker->word(),
            'weight' => $this->faker->numberBetween(-100, 999),
            'entryCount' => $this->faker->numberBetween(-100, -1),
        ];
        $user = User::find(80000);
        foreach ($invalid as $key => $value) {
            $tmp = $param;
            $tmp[$key] = $value;
            $this->signIn($user)->postJson(
                route("truck.queries.store"),
                $tmp
            )->assertStatus(400);
        }
    }
    /**
     * 询价单创建成功-自动填写EntryCount
     * @group TruckService
     */
    public function testCreateQueryModelWithNullEntryCountSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->entryCount = null;
        $query->fillDefault()->save();
        $this->assertEquals($query->entryCount, 1);
    }
    /**
     * 询价单创建失败-到港时间错误
     * @group TruckService
     */
    public function testCreateQueryModelWithWroingDeliveryEndFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->predictedDeliveryEnd = Carbon::now()->addMonth(2);
        $this->expectExceptionMessage('预计到港时间和预计截止时间间隔不能超过4周');
        $query->checkdate();
    }
    /**
     * 询价单更新失败 - 非草稿
     */
    public function testUpdateQueryWithNonDraftFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->status = $this->faker->randomElement([
            TruckQueryOrder::STATE_QUERING,
            TruckQueryOrder::STATE_ANSWERED,
            TruckQueryOrder::STATE_AUTO_RESPONSED,
            TruckQueryOrder::STATE_OUTDATED,
            TruckQueryOrder::STATE_USED,
        ]);
        $query->save();
        $this->signIn($query->user)->patchJson(
            route("truck.queries.update", ['query' => $query->id]),
            [
                'dock' => $this->faker->word(),
                'country' => $this->faker->randomElement(['US','CA','DE']),
                'state' => $this->faker->regexify('[A-Z]{2}'),
                'city' => $this->faker->word(),
                'zipcode' => $this->faker->numerify('#####'),
                'address' => $this->faker->word(),
                'containerStandard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ','Other']),
                'standard_remark' => $this->faker->sentence(),
                'isDangerous' => $this->faker->boolean(),
                'liveOrDrop' => $this->faker->randomElement(['live','drop']),
                'weight' => $this->faker->randomFloat(2, 1000, 30000),
                'entryCount' => $this->faker->randomDigitNot(0),
                'predictedDeliveryStart' => $this->faker->dateTimeBetween('today', '+4 weeks')->format('Y-m-d'),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u4e0d\u80fd\u4fee\u6539\u8be2\u4ef7\u5355'); //不能修改询价单
    }
    /**
     * 询价单更新失败 - 预计到港时间错误
     * @group TruckService
     */
    public function testUpdateQueryWithWrongPredictedDeliveryStartFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $this->signIn($query->user)->patchJson(
            route("truck.queries.update", ['query' => $query->id]),
            [
                'predictedDeliveryStart' => Carbon::now()->addMonth('2 months'),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u9884\u8ba1\u5230\u6e2f\u65f6\u95f4\u9700\u8981\u665a\u4e8e\u5f53\u524d\u65f6\u95f4'); //预计到港时间需要晚于当前时间
    }
    /**
     * 询价单创建失败-非法输入
     * @group TruckService
     */
    public function testUpdateQueryWithInvalidParamFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $invalid = [
            'dock' => $this->faker->text(300),
            'country' => $this->faker->regexify('[A-Z]{3}'),
            'state' => $this->faker->regexify('[A-Z]{3}'),
            'zipcode' => $this->faker->numerify('###########'),
            'containerStandard' => $this->faker->word(),
            'isDangerous' => $this->faker->word(),
            'liveOrDrop' => $this->faker->word(),
            'weight' => $this->faker->numberBetween(-100, 999),
            'entryCount' => $this->faker->numberBetween(-100, -1),
        ];
        foreach ($invalid as $key => $value) {
            $this->signIn($query->user)->patchJson(
                route("truck.queries.update", ['query' => $query->id]),
                [$key => $value]
            )->assertStatus(422);
        }
    }
    /**
     * 询价单校验 - 已过期
     * @group TruckService
     */
    public function testCheckQueryValidBeforeFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->validBefore = Carbon::now()->subDay();
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->expectExceptionMessage('该报价已过期');
        $query->valid();
    }
    /**
     * 询价单提交备注-成功
     * @group TruckService
     */
    public function testSubmitQueryClientRemarkSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $user = User::find($query->userId);
        $this->signIn($user)->patchJson(
            route("truck.queries.update", ['query' => $query->id]),
            [ 'client_remark' => $this->faker->sentence()]
        )->assertStatus(200);
    }
    /**
     * 询价单提交失败-缺少国家代码
     * @group TruckService
     */
    public function testSubmitQueryWithNullCountryFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->country = null;
        $this->expectExceptionMessage('请填写国家代码');
        $query->runEvent('query');
    }
    /**
     * 询价单提交失败-缺少收货州
     * @group TruckService
     */
    public function testSubmitQueryWithNullStateFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->state = null;
        $this->expectExceptionMessage('请填写收货州');
        $query->runEvent('query');
    }
    /**
     * 询价单提交失败-缺少收货城市
     * @group TruckService
     */
    public function testSubmitQueryWithNullCityFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->city = null;
        $this->expectExceptionMessage('请填写收货城市');
        $query->runEvent('query');
    }
    /**
     * 询价单提交失败-预计到港时间必须大于当前时间
     * @group TruckService
     */
    public function testSubmitQueryWithWrongTimeFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->predictedDeliveryStart = Carbon::now()->subHour();
        $this->expectExceptionMessage('预计到港时间必须大于当前时间');
        $query->runEvent('query');
    }
    /**
     * 询价单回复失败-运费小于0
     * @group TruckService
     */
    public function testAnswerQueryWithWrongDrayageFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->status = TruckQueryOrder::STATE_QUERING;
        $query->drayage = $this->faker->numberBetween(-100, 0);
        $this->expectExceptionMessage('运费必须大于0');
        $query->runEvent('answer');
    }
    /**
     * 询价单提交成功 - 自动回复
     * @group TruckService
     */
    public function testSubmitQueryAndAutoRespondSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create(
            [
                'dock' => 'Los Angeles/Long Beach',
                'zipcode' => $this->faker->randomElement(array_keys(config('truck_drayage_auto_respond'))),
                'containerStandard' => $this->faker->randomElement(['20GP','40GP','40HQ','45HQ'])
            ]
        );
        $this->signIn($query->user)->patchJson(
            route("truck.queries.update", ['query' => $query->id]),
            [ 'event' => 'query']
        )->assertStatus(200);
        $query->refresh();
        $this->assertEquals($query->currentState(), TruckQueryOrder::STATE_AUTO_RESPONSED);
    }
    /**
     * 询价单查看过期
     * @group TruckService
     */
    public function testQueryOutdatedSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'validBefore' => Carbon::now()->subHour(),
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        Redis::del(TruckQueryOrder::CACHE_OUTEDATED_KEY);
        $query->save();
        $user = User::find($query->userId);
        $this->signIn($user)->get(route("truck.queries.index"))->assertStatus(200);
        $query->refresh();
        $this->assertEquals($query->currentState(), TruckQueryOrder::STATE_OUTDATED);
    }
    /**
     * 询价单查看详情
     * @group TruckService
     */
    public function testQueryDetailsSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->adminUser;
        $user = $query->user;
        $res = $this->signIn($user)->get(route(
            "truck.queries.show",
            ['query' => $query->id]
        ))->assertStatus(200)->decodeResponseJson();
        $drayageName = $query->getDrayageChargeName();
        $chassisName = $query->getChassisChargeName();
        foreach ($res['data']['charge_items'] as $val) {
            if ($val['name'] == $drayageName) {
                $this->assertEquals($val['price'], $query->drayage);
            }
            if ($val['name'] == $chassisName) {
                $this->assertEquals($val['price'], 888);
            }
        }
    }
    /**
     * 询价单查看详情失败
     * @group TruckService
     */
    public function testQueryDetailFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $user = User::find(80000);
        $this->signIn($user)->get(route(
            "truck.queries.show",
            ['query' => $query->id]
        ))->assertStatus(422);
    }
    /**
     * 询价单列表查询
     * @group TruckService
     */
    public function testQueryWithParamsSuccess()
    {
        $user = User::find(80000);
        $params = [
            'status' => TruckQueryOrder::STATE_ANSWERED,
            'querySN' => $this->faker->numerify('TQ8###########'),
            'liveOrDrop' => $this->faker->randomElement(['live','drop']),
            'predictedDeliveryStart' => $this->faker->dateTimeThisMonth()->format('Y-m-d'),
            'predictedDeliveryEnd' => $this->faker->dateTimeThisMonth()->format('Y-m-d'),
            'orderBy' => $this->faker->randomElement(['status','created_at']),
            'orderDir' => $this->faker->randomElement(['asc','desc'])
        ];
        foreach ($params as $key => $value) {
            $this->signIn($user)->get(route(
                "truck.queries.index",
                [$key => $value]
            ))->assertStatus(200);
        }
    }
    /**
     * 询价单作废成功
     * @group TruckService
     */
    public function testQueryDeleteSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $user = User::find($query->userId);
        $this->signIn($user)->deleteJson(route(
            "truck.queries.destroy",
            ['query' => $query->id]
        ))->assertStatus(200);
    }
    /**
     * 询价单作废失败- 非草稿状态
     * @group TruckService
     */
    public function testQueryDeleteWrongStatusFail()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $query->status = $this->faker->randomElement([
            TruckQueryOrder::STATE_QUERING,
            TruckQueryOrder::STATE_ANSWERED,
            TruckQueryOrder::STATE_AUTO_RESPONSED,
            TruckQueryOrder::STATE_USED,
            TruckQueryOrder::STATE_OUTDATED,
        ]);
        $query->save();
        $user = User::find($query->userId);
        $this->signIn($user)->deleteJson(route(
            "truck.queries.destroy",
            ['query' => $query->id]
        ))->assertStatus(422);
    }
    /**
     * 批量导入询价单
     * @group TruckService
     */
    public function testBatchCreateQuerySuccess()
    {
        $path = 'tests/old/files/test_truck_query_import.xlsx';
        $user = User::find(80000);
        $this->assertFileExists($path);
        $this->signIn($user)->postJson(
            route("truck.query-batch-store"),
            ['file' => new UploadedFile($path, 'test.xlsx')]
        )->assertStatus(200);
        // 成功导入5条数据
        $this->assertEquals(5, TruckQueryOrder::count());
    }
    /**
     * 批量删除询价单成功
     * @group TruckService
     */
    public function testBatchDeleteQuerySuccess()
    {
        $user = User::find(80000);
        factory(TruckQueryOrder::class, 10)->create([
            'userId' => $user->id,
        ]);
        $queryIds = TruckQueryOrder::where('userId', $user->id)->pluck('id')->toArray();
        $this->signIn($user)->deleteJson(
            route("truck.query-batch-delete"),
            ['ids' => $queryIds]
        )->assertStatus(200);
        // 成功删除全部数据
        $this->assertEquals(0, TruckQueryOrder::count());
    }
    /**
     * 批量删除询价单 - 非草稿状态不删除
     * @group TruckService
     */
    public function testBatchDeleteQueryNonDraftSuccess()
    {
        $nonDraft = [
            TruckQueryOrder::STATE_ANSWERED,
            TruckQueryOrder::STATE_AUTO_RESPONSED,
            TruckQueryOrder::STATE_QUERING,
            TruckQueryOrder::STATE_USED,
            TruckQueryOrder::STATE_OUTDATED,
        ];
        foreach ($nonDraft as $status) {
            $query = factory(TruckQueryOrder::class)->create();
            $query->status = $status;
            $query->save();
            $this->signIn($query->user)->deleteJson(
                route("truck.query-batch-delete"),
                ['ids' => [$query->id]]
            )->assertStatus(200);
            // 未删除非草稿状态
            $this->assertNotEmpty(TruckQueryOrder::find($query->id));
        }
    }
}

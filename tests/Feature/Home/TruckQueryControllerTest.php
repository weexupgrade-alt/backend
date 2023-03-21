<?php

namespace Tests\Feature\Home;

use App\User;
use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\TruckQueryOrder;
use Illuminate\Http\UploadedFile;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Redis;
use Illuminate\Foundation\Testing\WithFaker;

class TruckQueryControllerTest extends FeatureTestCase
{
    use WithFaker;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 询价单创建成功
     */
    public function test_create_query_success()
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
     */
    public function test_create_query_fail()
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
            'city' => $this->faker->realText(),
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
     * 询价单提交备注-成功
     */
    public function test_submit_query_client_remark_success()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $user = User::find($query->userId);
        $this->signIn($user)->patchJson(
            route("truck.queries.update", ['query' => $query->id]),
            [ 'client_remark' => $this->faker->sentence()]
        )->assertStatus(200);
    }
    /**
     * 询价单提交成功 - 自动回复
     */
    public function test_submit_query_success()
    {
        $query = factory(TruckQueryOrder::class)->create(
            [
                'dock' => 'Los Angeles/Long Beach',
                'zipcode' => $this->faker->randomElement(array_keys(config('truck_drayage_auto_respond')))
            ]
        );
        $user = User::find($query->userId);
        $this->signIn($user)->patchJson(
            route("truck.queries.update", ['query' => $query->id]),
            [ 'event' => 'query']
        )->assertStatus(200);
        $query->refresh();
        $this->assertEquals($query->currentState(), TruckQueryOrder::STATE_AUTO_RESPONSED);
    }
    /**
     * 询价单查看过期
     */
    public function test_query_outdated_success()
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
     */
    public function test_query_details_success()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $user = User::find($query->userId);
        $this->signIn($user)->get(route(
            "truck.queries.show",
            ['query'=> $query->id]
        ))->assertStatus(200);
    }
    /**
     * 询价单列表查询
     */
    public function test_query_with_params_success()
    {
        $user = User::find(80000);
        $params = [
            'status' => $this->faker->randomElement([
                TruckQueryOrder::STATE_DRAFT,
                TruckQueryOrder::STATE_QUERING,
                TruckQueryOrder::STATE_ANSWERED,
                TruckQueryOrder::STATE_AUTO_RESPONSED,
                TruckQueryOrder::STATE_USED,
                TruckQueryOrder::STATE_OUTDATED,
            ]),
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
     */
    public function test_query_delete_success()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $user = User::find($query->userId);
        $this->signIn($user)->deleteJson(route(
            "truck.queries.destroy",
            ['query'=> $query->id]
        ))->assertStatus(200);
    }
    /**
     * 询价单作废失败- 非草稿状态
     */
    public function test_query_delete_wrong_status_fail()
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
            ['query'=> $query->id]
        ))->assertStatus(422);
    }
    /**
     * 批量导入询价单
     */
    public function test_batch_create_query_success()
    {
        $path = 'tests/files/test_truck_query_import.xlsx';
        $user = User::find(80000);
        $this->assertFileExists($path);
        $this->signIn($user)->postJson(
            route("truck.query-batch-store"),
            ['file' => new UploadedFile($path, 'test.xlsx')]
        )->assertStatus(200);
        // 成功导入5条数据
        $this->assertEquals(5, TruckQueryOrder::count());
    }
}

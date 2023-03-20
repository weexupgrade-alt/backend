<?php

namespace Tests\Feature\Home;

use App\User;
use Carbon\Carbon;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use App\Models\TruckQueryOrder;
use App\Models\TruckDeliveryOrder;
use Database\Seeders\TestingSeeder;
use App\Services\Sender\SenderService;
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
        // mock sender-service
        $this->mock(SenderService::class, function (MockInterface $mock) {
            $mock->shouldReceive('email')->withAnyArgs()->andReturn([]);
        });
    }
    /**
     * 送货单创建成功
     */
    public function test_create_delivery_success()
    {
        $user = User::find(80000);
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $user->id,
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->signIn($user)->postJson(
            route("truck.deliveries.store"),
            [
                'deliverySN' => $this->faker->numerify('TD8###########'),
                'queryId' =>$query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
    /**
     * 送货单创建失败 - 询价单不是已回复状态
     */
    public function test_create_delivery_with_query_wrong_status_fail()
    {
        $user = User::find(80000);
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $user->id,
        ]);
        $query->status = $this->faker->randomElement([
            TruckQueryOrder::STATE_DRAFT,
            TruckQueryOrder::STATE_QUERING,
            TruckQueryOrder::STATE_OUTDATED,
            TruckQueryOrder::STATE_USED
        ]);
        $query->save();
        $this->signIn($user)->postJson(
            route("truck.deliveries.store"),
            [
                'queryId' =>$query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u8be2\u4ef7\u5355\u5fc5\u987b\u662f\u5df2\u56de\u590d\u7684'); //询价单必须是已回复的
    }
    /**
     * 送货单创建失败 - 卸船时间晚于免堆截止时间
     */
    public function test_create_delivery_with_wrong_unload_time_fail()
    {
        $user = User::find(80000);
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $user->id,
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->signIn($user)->postJson(
            route("truck.deliveries.store"),
            [
                'queryId' => $query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => Carbon::now(),
                'shipUnloadAt' => Carbon::now()->addDay(),
                'freeChargeUntil' => Carbon::now()->addHour()
            ]
        )->assertStatus(422)
        ->assertSeeText('\u5378\u8239\u65f6\u95f4\u4e0d\u80fd\u665a\u4e8e\u514d\u5806\u622a\u6b62\u65f6\u95f4'); //卸船时间不能晚于免堆截止时间
    }
    /**
     * 送货单创建失败 - 非法输入
     */
    public function test_create_delivery_with_invalid_input_fail()
    {
        $user = User::find(80000);
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $user->id,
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
            $this->signIn($user)->postJson(
                route("truck.deliveries.store"),
                $tmp
            )->assertStatus(422);
        }
    }
    /**
     * 送货单更新DOURL - 成功
     */
    public function test_update_delivery_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $user = User::find($delivery->userId);
        $this->signIn($user)->patchJson(
            route("truck.deliveries.update", ['delivery' => $delivery->id]),
            ['dourl' => $this->faker->word()]
        )->assertStatus(200);
    }
    /**
     * 送货单详情
     */
    public function test_delivery_show_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $user = User::find($delivery->userId);
        $this->signIn($user)->get(
            route("truck.deliveries.show", ['delivery'=> $delivery->id])
        )->assertStatus(200);
    }
    /**
     * 送货单复制-成功
     */
    public function test_delivery_duplicate_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $user = User::find($delivery->userId);
        $this->signIn($user)->postJson(
            route("truck.duplicate"),
            ['delivery_id'=> $delivery->id]
        )->assertStatus(200);
    }
    /**
     * 送货单复制-失败
     */
    public function test_delivery_duplicate_fail()
    {
        $user = User::find(80000);
        $this->signIn($user)->postJson(
            route("truck.duplicate"),
            ['delivery_id'=> $this->faker->numerify('###########')]
        )->assertStatus(422)
        ->assertSeeText('\u9001\u8d27\u5355\u672a\u627e\u5230');  //送货单未找到
    }
    /**
     * 送货单复制-失败询价单不是已回复的
     */
    public function test_delivery_duplicate_wrong_status_of_query_fail()
    {
        $user = User::find(80000);
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->status = $this->faker->randomElement([
            TruckQueryOrder::STATE_DRAFT,
            TruckQueryOrder::STATE_QUERING,
            TruckQueryOrder::STATE_OUTDATED,
            TruckQueryOrder::STATE_USED,
        ]);
        $query->save();
        $this->signIn($user)->postJson(
            route("truck.duplicate"),
            ['delivery_id'=> $delivery->id]
        )->assertStatus(422);
    }
    /**
     * 送货单提交-成功
     */
    public function test_delivery_submit_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $user = User::find($delivery->userId);
        $this->signIn($user)->patchJson(
            route("truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event'=> 'submit']
        )->assertStatus(200);
    }
    /**
     * 送货单发送邮件成功
     */
    public function test_delivery_send_email_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = TruckDeliveryOrder::STATE_SUBMITTED;
        $user = User::find($delivery->userId);
        $this->signIn($user)->postJson(
            route("truck.upload-do-link", ['id'=> $delivery->id])
        )->assertStatus(200);
    }
    /**
     * 送货单列表查询
     */
    public function test_delivery_list_success()
    {
        $user = User::find(80000);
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
            'deliverySN' => $this->faker()->numerify('TD8###########'),
            'containerNumber' => $this->faker()->regexify('[A-Z]{4}\d{7}'),
            'arrivedAtRange' => Carbon::now()->format('Y-m-d') . ' - ' . Carbon::now()->addDay()->format('Y-m-d'),
            'orderBy' => $this->faker->randomElement(['state','created_at','arrivedAt','shipUnloadAt','freeChargeUntil']),
            'orderDir' => $this->faker->randomElement(['asc','desc'])
        ];
        foreach ($params as $key => $value) {
            $this->signIn($user)->get(
                route("truck.deliveries.index", [$key => $value])
            )->assertStatus(200);
        }
    }
}

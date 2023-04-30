<?php

namespace Tests\Feature\Home;

use App\User;
use Carbon\Carbon;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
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
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => []
        ]);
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
     * @group TruckService
     */
    public function testCreateDeliverySuccess()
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
                'queryId' => $query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
    /**
     * 送货单创建成功 - 自动回复询价单
     * @group TruckService
     */
    public function testCreateDeliveryWithAutoRespondSuccess()
    {
        $user = User::find(80000);
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $user->id,
        ]);
        $query->status = TruckQueryOrder::STATE_AUTO_RESPONSED;
        $query->save();
        $this->signIn($user)->postJson(
            route("truck.deliveries.store"),
            [
                'deliverySN' => $this->faker->numerify('TD8###########'),
                'queryId' => $query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(200);
    }
    /**
     * 送货单创建失败 - 询价单不是已回复状态
     * @group TruckService
     */
    public function testCreateDeliveryWithQueryWrongStatusFail()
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
                'queryId' => $query->id,
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => $this->faker->dateTimeBetween('today', '+1 day')->format('Y-m-d'),
            ]
        )->assertStatus(422)
        ->assertSeeText('\u8be2\u4ef7\u5355\u5fc5\u987b\u662f\u5df2\u56de\u590d\u7684'); //询价单必须是已回复的
    }
    /**
     * 送货单创建失败 - 卸船时间晚于免堆截止时间
     * @group TruckService
     */
    public function testCreateDeliveryWithWrongUnloadTimeFail()
    {
        $user = User::find(80000);
        $query = factory(TruckQueryOrder::class)->create([
            'userId' => $user->id,
            'validBefore' => Carbon::now()->addDays(10)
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
     * @group TruckService
     */
    public function testCreateDeliveryWithInvalidInputFail()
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
     * 送货单创建失败 - queryId参数不正确
     * @group TruckService
     */
    public function testCreateDeliveryWithWrongQueryIdFail()
    {
        $this->expectException(LogicException::class);
        TruckDeliveryOrder::create([
            'queryId' => $this->faker->numerify('#######'),
            'email' => $this->faker->lexify('??????@example.com'),
            'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'arrivedAt' => Carbon::now(),
            'shipUnloadAt' => Carbon::now()->addDay(),
            'freeChargeUntil' => Carbon::now()->addHour()
        ]);
    }
    /**
     * 送货单创建失败 - queryId参数丢失
     * @group TruckService
     */
    public function testCreateDeliveryWithNullQueryIdFail()
    {
        $this->expectException(LogicException::class);
        TruckDeliveryOrder::create([
            'email' => $this->faker->lexify('??????@example.com'),
            'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'arrivedAt' => Carbon::now(),
            'shipUnloadAt' => Carbon::now()->addDay(),
            'freeChargeUntil' => Carbon::now()->addHour()
        ]);
    }
    /**
     * 送货单更新失败 - query order 丢失
     * @group TruckService
     */
    public function testCreateDeliveryWithNullQueryFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->queryId = (int)$this->faker->numerify('########');
        $this->expectExceptionMessage('未找到关联的询价单');
        $delivery->checkDetails();
    }
    /**
     * 送货单更新DOURL - 成功
     * @group TruckService
     */
    public function testUpdateDeliverySuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $user = User::find($delivery->userId);
        $this->signIn($user)->patchJson(
            route("truck.deliveries.update", ['delivery' => $delivery->id]),
            ['dourl' => $this->faker->word()]
        )->assertStatus(200);
    }
    /**
     * 送货单更新邮件地址 - 失败
     * @group TruckService
     */
    public function testUpdateDeliveryEmailFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $user = User::find($delivery->userId);
        $this->signIn($user)->patchJson(
            route("truck.deliveries.update", ['delivery' => $delivery->id]),
            ['email' => $this->faker->email() . ',worngemailaddress']
        )->assertStatus(422)
        ->assertSeeText('\u90ae\u4ef6\u5730\u5740\u4e0d\u6b63\u786e'); //邮件地址不正确
    }
    /**
     * 送货单更新失败 - 非法 event
     * @group TruckService
     */
    public function testUpdateDeliveryWithWrongEventFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $user = User::find($delivery->userId);
        $this->signIn($user)->patchJson(
            route("truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => $this->faker->word()]
        )->assertStatus(422)
        ->assertSeeText('\u60a8\u4e0d\u80fd\u6267\u884c\u5f53\u524d\u4e8b\u4ef6'); //您不能执行当前事件
    }

    /**
     * 送货单详情
     * @group TruckService
     */
    public function testDeliveryShowSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->admin;
        $delivery->links;
        $user = $delivery->user;
        $this->signIn($user)->get(
            route("truck.deliveries.show", ['delivery' => $delivery->id])
        )->assertStatus(200);
    }
    /**
     * 送货单复制-成功
     * @group TruckService
     */
    public function testDeliveryDuplicateSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->entryCount = 2;
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $user = User::find($delivery->userId);
        $this->signIn($user)->postJson(
            route("truck.duplicate"),
            ['delivery_id' => $delivery->id]
        )->assertStatus(200);
    }
    /**
     * 送货单复制-失败
     * @group TruckService
     */
    public function testDeliveryDuplicateFail()
    {
        $user = User::find(80000);
        $this->signIn($user)->postJson(
            route("truck.duplicate"),
            ['delivery_id' => $this->faker->numerify('###########')]
        )->assertStatus(422)
        ->assertSeeText('\u9001\u8d27\u5355\u672a\u627e\u5230');  //送货单未找到
    }
    /**
     * 送货单复制-失败询价单不是已回复的
     * @group TruckService
     */
    public function testDeliveryDuplicateWrongStatusOfQueryFail()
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
            ['delivery_id' => $delivery->id]
        )->assertStatus(422);
    }
    /**
     * 送货单复制-失败询价单已使用
     * @group TruckService
     */
    public function testDeliveryDuplicateUsedQueryFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $user = User::find($delivery->userId);
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->entryCount = 1;
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->signIn($user)->postJson(
            route("truck.duplicate"),
            ['delivery_id' => $delivery->id]
        )->assertStatus(422);
    }
    /**
     * 送货单提交-成功
     * @group TruckService
     */
    public function testDeliverySubmitSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $user = User::find($delivery->userId);
        $this->signIn($user)->patchJson(
            route("truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'submit']
        )->assertStatus(200);
    }
    /**
     * 送货单发送邮件成功
     * @group TruckService
     */
    public function testDeliverySendEmailSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = TruckDeliveryOrder::STATE_SUBMITTED;
        $user = User::find($delivery->userId);
        $this->signIn($user)->postJson(
            route("truck.upload-do-link", ['id' => $delivery->id])
        )->assertStatus(200);
    }
    /**
     * 送货单列表查询
     * @group TruckService
     */
    public function testDeliveryListSuccess()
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

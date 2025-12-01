<?php

namespace Tests\Feature\Admin;

use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class TruckQueryControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([], [
            'getTruckChargesWithDefault' => []
        ]);
    }
    /**
     * 回复询价单成功
     * @group TruckService
     */
    public function testQueryAnswerSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'drayage' => 0,
            'validBefore' => null
        ]);
        $query->status = TruckQueryOrder::STATE_QUERING;
        $query->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.queries.update", ['query' => $query->id]),
            [
                'drayage' => $this->faker->randomFloat(2, 1, 100000),
                'validBefore' => Carbon::now(),
                'host_remark' => $this->faker->sentence(),
                'event' => 'answer'
            ]
        )->assertStatus(200);
    }
    /**
     * 回复询价单成功
     * @group TruckService
     */
    public function testQueryUpdateDrayageSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'drayage' => 0,
            'validBefore' => null
        ]);
        $query->status = TruckQueryOrder::STATE_QUERING;
        $query->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.queries.update", ['query' => $query->id]),
            [
                'drayage' => $this->faker->randomFloat(2, 1, 100000),
            ]
        )->assertStatus(200);
    }
    /**
     * 回复询价单失败 - 不能编辑
     * @group TruckService
     */
    public function testQueryUpdateDrayageWithWrongStatusFail()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'drayage' => 0,
            'validBefore' => null
        ]);
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.queries.update", ['query' => $query->id]),
            [
                'drayage' => $this->faker->randomFloat(2, 1, 100000),
            ]
        )->assertStatus(422)
        ->assertSeeText("\u4e0d\u80fd\u4fee\u6539\u8fd9\u4e2a\u8be2\u4ef7\u5355"); //不能修改这个询价单
    }
    /**
     * 回复询价单失败-价格错误
     * @group TruckService
     */
    public function testQueryAnswerDrayageFail()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'drayage' => 0,
            'validBefore' => null
        ]);
        $query->status = TruckQueryOrder::STATE_QUERING;
        $query->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.queries.update", ['query' => $query->id]),
            [
                'drayage' => $this->faker->randomElement([-1, 0, 100001]),
                'validBefore' => Carbon::now(),
                'event' => 'answer'
            ]
        )->assertStatus(422)->assertSeeText('\u8fd0\u8d39\u586b\u5199\u6709\u8bef'); // 运费填写有误
    }
    /**
     * 回复询价单失败-时间错误
     * @group TruckService
     */
    public function testQueryAnswerValidFail()
    {
        $query = factory(TruckQueryOrder::class)->create([
            'drayage' => 0,
            'validBefore' => null
        ]);
        $query->status = TruckQueryOrder::STATE_QUERING;
        $query->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.queries.update", ['query' => $query->id]),
            [
                'drayage' => $this->faker->randomFloat(2, 1, 100000),
                'validBefore' => Carbon::now()->subDay(),
                'event' => 'answer'
            ]
        )->assertStatus(422)
        ->assertSeeText('\u6709\u6548\u65f6\u95f4\u5fc5\u987b\u5927\u4e8e\u5f53\u524d\u65f6\u95f4'); // 有效时间必须大于当前时间
    }
    /**
     * 询价单查看详情
     * @group TruckService
     */
    public function testQueryDetailsSuccess()
    {
        $query = factory(TruckQueryOrder::class)->create();
        $this->adminSignIn()->get(route(
            "admin.truck.queries.show",
            ['query' => $query->id]
        ))->assertStatus(200);
    }
    /**
     * 询价单列表查询
     * @group TruckService
     */
    public function testQueryWithParamsSuccess()
    {
        $params = [
            'userId' => 80000,
            'status' => $this->faker->randomElement(['draft','quering','answered','used','outdated']),
            'querySN' => $this->faker->numerify('TQ8###########'),
            'liveOrDrop' => $this->faker->randomElement(['live','drop']),
            'predictedDeliveryStart' => $this->faker->dateTimeThisMonth()->format('Y-m-d'),
            'predictedDeliveryEnd' => $this->faker->dateTimeThisMonth()->format('Y-m-d'),
            'orderBy' => $this->faker->randomElement(['status','created_at']),
            'orderDir' => $this->faker->randomElement(['asc','desc'])
        ];
        foreach ($params as $key => $value) {
            $this->adminSignIn()->get(route(
                "admin.truck.queries.index",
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
        $query->status = TruckQueryOrder::STATE_ANSWERED;
        $query->save();
        $this->adminSignIn()->deleteJson(route(
            "admin.truck.queries.destroy",
            ['query' => $query->id]
        ))->assertStatus(200);
    }
    /**
     * 询价单作废失败-已有送货单
     * @group TruckService
     */
    public function testQueryDeleteWithDeliveryFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $this->adminSignIn()->deleteJson(route(
            "admin.truck.queries.destroy",
            ['query' => $delivery->queryId]
        ))->assertStatus(422)
        ->assertSeeText('\u8be5\u8be2\u4ef7\u5355\u4e0d\u80fd\u4f5c\u5e9f'); //该询价单不能作废
    }
}

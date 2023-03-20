<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use App\ChargeDetail;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\TruckQueryOrder;
use App\Models\TruckDeliveryOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class TruckDeliveryControllerTest extends FeatureTestCase
{
    use WithFaker;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }
    /**
     * 送货单更新数据 - 成功
     */
    public function test_update_delivery_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            [
                'email' => $this->faker->lexify('??????@example.com'),
                'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'arrivedAt' => Carbon::now(),
                'freePerDiemUntil' => $this->faker->randomDigit(),
                'shipUnloadAt' => Carbon::now()->addHours(2),
                'host_remark' => $this->faker->sentence(),
            ]
        )->assertStatus(200);
    }
    /**
     * 送货单更新收费项目 - 成功
     */
    public function test_update_delivery_charge_detail_success()
    {
        $chargeItems = [];
        foreach (config('truck_charge_details') as $item) {
            if (empty($item['mutex'])) {
                $item['amount'] = 1;
                $item['final_price'] = $item['price'];
                $chargeItems[] = $item;
            }
        }
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->chargeTable = $this->faker->randomElements($chargeItems);
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            [
                'chargeTable' => $this->faker->randomElements($chargeItems)
            ]
        )->assertStatus(200);
    }
    /**
     * 预约送货单成功
     */
    public function test_delivery_appoint_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_SUBMITTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'appoint','appointed_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 预约送货单失败
     */
    public function test_delivery_appoint_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_SUBMITTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'appoint']
        )->assertStatus(422)
        ->assertSeeText("\u9884\u7ea6\u65f6\u95f4\u5fc5\u586b"); // 预约时间必填
    }
    /**
     * 送货单提柜成功
     */
    public function test_delivery_load_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => Carbon::now(),
            'loaded_at' => null,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->drayage = $this->faker->randomFloat(2, 1, 2000);
        $query->save();
        $delivery->state = TruckDeliveryOrder::STATE_APPOINTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'load','loaded_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 送货单提柜失败-余额+信用不足
     */
    public function test_delivery_load_credit_check_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => Carbon::now(),
            'loaded_at' => null,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->drayage = $this->faker->randomFloat(2, 2000, 4000);
        $query->save();
        $delivery->state = TruckDeliveryOrder::STATE_APPOINTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'load','loaded_at' => Carbon::now()]
        )->assertStatus(422)
        ->assertSeeText("\u7528\u6237\u5f53\u524d\u4f59\u989d\u4e0d\u8db3"); // 用户当前余额不足
    }
    /**
     * 送货单提柜失败-未填写提柜时间
     */
    public function test_delivery_load_time_check_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => Carbon::now(),
            'loaded_at' => null,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->drayage = $this->faker->randomFloat(2, 1000, 2000);
        $query->save();
        $delivery->state = TruckDeliveryOrder::STATE_APPOINTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'load']
        )->assertStatus(422)
        ->assertSeeText("\u63d0\u67dc\u65f6\u95f4\u5fc5\u586b"); // 提柜时间必填
    }
    /**
     * 送货单送达成功
     */
    public function test_delivery_deliver_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHours(2),
            'loaded_at' => Carbon::now()->subHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_LOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'deliver','delivered_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 送货单送达失败-时间错误
     */
    public function test_delivery_delivered_at_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'loaded_at' => Carbon::now()->addHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_LOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'deliver','delivered_at' => Carbon::now()]
        )->assertStatus(422)
        ->assertSeeText("\u4e4b\u540e\u7684\u4e00\u4e2a\u65e5\u671f"); // 之后的一个日期
    }
    /**
     * 送货单送达失败-未填写送达时间
     */
    public function test_delivery_null_delivered_at_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'delivered_at' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_LOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'deliver']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u8f93\u5165\u9001\u8fbe\u65f6\u95f4"); // 请输入送达时间
    }
    /**
     * 送货单卸柜成功
     */
    public function test_delivery_unload_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'unloaded_at' => null,
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_DELIVERED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'unload']
        )->assertStatus(200);
    }
    /**
     * 送货单还柜成功
     */
    public function test_delivery_return_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'unloaded_at' => Carbon::now()->subHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_UNLOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'return', 'returned_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 送货单还柜失败-时间错误
     */
    public function test_delivery_returned_at_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'unloaded_at' => Carbon::now()->addHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_UNLOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'return', 'returned_at' => Carbon::now()]
        )->assertStatus(422)
        ->assertSeeText("\u4e4b\u540e\u7684\u4e00\u4e2a\u65e5\u671f"); // 之后的一个日期
    }
    /**
     * 送货单还柜失败-未填写时间
     */
    public function test_delivery_null_returned_at_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'returned_at' => null,
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_UNLOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'return']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u8f93\u5165\u8fd8\u67dc\u65f6\u95f4"); // 请输入还柜时间
    }
    /**
     * 送货单扣费成功
     */
    public function test_delivery_charge_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
            TruckDeliveryOrder::STATE_RETURNED,
            TruckDeliveryOrder::STATE_UNCHARGED,
        ]);
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckDeliveryOrder::class)->where('chargeable_id', $delivery->id)->count();
        // 送货单至少会有运费和车架费两项收费
        $this->assertEquals($detailCount, 2);
    }
    /**
     * 送货单扣费失败-非扣费状态
     */
    public function test_delivery_charge_state_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_DRAFT,
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText("Cant run event finish");
    }
    /**
     * 送货单完成失败-缺失POD
     */
    public function test_delivery_finish_null_pod_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'pod' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_RETURNED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u4e0a\u4f20POD"); // 请上传POD
    }
    /**
     * 送货单完成失败-缺失EIR
     */
    public function test_delivery_finish_null_eir_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'eir' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_RETURNED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u4e0a\u4f20EIR"); // 请上传POD
    }
    /**
     * 送货单更新扣费项目-非互斥项
     */
    public function test_delivery_add_charge_item_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $delivery->save();
        $query = TruckQueryOrder::find($delivery->queryId);
        $chassisName = $query->isOverweight() ? $delivery->getTriAxleChargeName() : $delivery->getChassisChargeName();
        $sum = 0;
        $submit = [];
        foreach ($query->chargeItems as $item) {
            if ($item['name'] == $chassisName || empty($item['mutex'])) {
                $item['amount'] = 1;
                $price = round($item['price'], 2);
                if ($price == 0) {
                    $price = $this->faker()->randomFloat(2, 100, 200);
                }
                $item['final_price'] = $price;
                $submit[] = $item;
                $sum = round($sum + $price, 2);
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['chargeTable' => $submit]
        )->assertStatus(200);
        // 总价相等
        $delivery->refresh();
        $this->assertEquals($delivery->getPrice(), $sum);
    }
    /**
     * 送货单更新扣费项目失败-超重
     */
    public function test_delivery_add_mutex_charge_item_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $delivery->save();
        $query = TruckQueryOrder::find($delivery->queryId);
        $mutex = [];
        foreach ($query->chargeItems as $item) {
            if (starts_with($item['name'], $delivery->getOverweightChargeName())) {
                $item['amount'] = 1;
                $item['final_price'] = $item['price'];
                $mutex[] = $item;
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['chargeTable' => $mutex]
        )->assertStatus(422)
        ->assertSeeText('\u4e0e\u5df2\u6709\u9879\u76ee\u51b2\u7a81'); // 与已有项目冲突
    }
    /**
     * 送货单更新扣费项目失败-删除车架费
     */
    public function test_delivery_delete_chassis_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $delivery->save();
        $query = TruckQueryOrder::find($delivery->queryId);
        $chassisName = $query->isOverweight() ? $delivery->getTriAxleChargeName() : $delivery->getChassisChargeName();
        $item = $delivery->getChargeItem($chassisName);
        $item['amount'] = 0;
        $item['final_price'] = 0;
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
            ['chargeTable' => [$item]]
        )->assertStatus(422)
        ->assertSeeText('\u8f66\u67b6\u8d39\u4e0d\u80fd\u5220\u9664'); // 车架费不能删除
    }
    /**
     * 送货单更新扣费项目失败-非法输入
     */
    public function test_delivery_wrong_charge_item_fail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $delivery->save();
        $query = TruckQueryOrder::find($delivery->queryId);
        foreach ($query->chargeItems as $item) {
            if ($item['name'] == $delivery->getDrayageChargeName()) {
                continue;
            }
            $item['amount'] = $this->faker->numberBetween(-100, 100);
            $item['final_price'] = $this->faker->numberBetween(-100, -1);
            $this->adminSignIn()->patchJson(
                route("admin.truck.deliveries.update", ['delivery'=> $delivery->id]),
                ['chargeTable' => [$item]]
            )->assertStatus(422);
        }
    }
    /**
     * 送货单详情
     */
    public function test_delivery_show_success()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $this->adminSignIn()->get(
            route("admin.truck.deliveries.show", ['delivery'=> $delivery->id])
        )->assertStatus(200);
    }
    /**
     * 送货单列表查询
     */
    public function test_delivery_list_success()
    {
        $params = [
            'state' => $this->faker->randomElement(['draft','submitted','appointed','loaded','delivered','unloaded','returned','finished','uncharged']),
            'deliverySN' => $this->faker()->numerify('TD8###########'),
            'containerNumber' => $this->faker()->regexify('[A-Z]{4}\d{7}'),
            'arrivedAtRange' => Carbon::now()->format('Y-m-d') . ' - ' . Carbon::now()->addDay()->format('Y-m-d'),
            'orderBy' => $this->faker->randomElement(['state','created_at','arrivedAt','shipUnloadAt','freeChargeUntil']),
            'orderDir' => $this->faker->randomElement(['asc','desc'])
        ];
        foreach ($params as $key => $value) {
            $this->adminSignIn()->get(
                route("admin.truck.deliveries.index", [$key => $value])
            )->assertStatus(200);
        }
    }
}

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
            'credit' => 2000,
            'balance' => 2000,
        ], [
            'getTruckChargesWithDefault' => []
        ]);
        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }
    /**
     * 送货单更新数据 - 成功
     * @group TruckService
     */
    public function testUpdateDeliverySuccess()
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
     * @group TruckService
     */
    public function testUpdateDeliveryChargeDetailSuccess()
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
     * 送货单更新失败 - 提交空文件
     * @group TruckService
     */
    public function testUpdateDeliveryWithEmptyFileFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['extra_files' => []]
        )->assertStatus(422)
        ->assertSeeText('\u8d85\u91cd\u6587\u4ef6\u4e0d\u80fd\u4e3a\u7a7a'); //超重文件不能为空
    }
    /**
     * 送货单更新失败 - 超重未提交文件
     * @group TruckService
     */
    public function testUpdateDeliveryOverweightWithNullFileFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'extra_files' => null,
        ]);
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $delivery->save();
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->weight = 2000;
        $query->save();
        $submit = [];
        foreach ($query->chargeItems as $item) {
            if (starts_with($item['name'], $delivery->getOverweightChargeName())) {
                $item['amount'] = 1;
                $item['final_price'] = $item['price'];
                $submit[] = $item;
                break;
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => $submit]
        )->assertStatus(422);
    }
    /**
     * 预约送货单成功
     * @group TruckService
     */
    public function testDeliveryAppointSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_SUBMITTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'appoint','appointed_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 预约送货单失败
     * @group TruckService
     */
    public function testDeliveryAppointFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_SUBMITTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'appoint']
        )->assertStatus(422)
        ->assertSeeText("\u9884\u7ea6\u65f6\u95f4\u5fc5\u586b"); // 预约时间必填
    }
    /**
     * 送货单提柜成功
     * @group TruckService
     */
    public function testDeliveryLoadSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => Carbon::now(),
            'loaded_at' => null,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->drayage = $this->faker->randomFloat(2, 1, 1999);
        $query->save();
        $delivery->state = TruckDeliveryOrder::STATE_APPOINTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'load','loaded_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 送货单提柜失败-余额+信用不足
     * @group TruckService
     */
    public function testDeliveryLoadCreditCheckFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHour(),
            'appointed_at' => Carbon::now(),
            'loaded_at' => null,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $query->drayage = $this->faker->randomFloat(2, 4001, 5000);
        $query->save();
        $delivery->state = TruckDeliveryOrder::STATE_APPOINTED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'load','loaded_at' => Carbon::now()]
        )->assertStatus(422)
        ->assertSeeText("\u7528\u6237\u5f53\u524d\u4f59\u989d\u4e0d\u8db3"); // 用户当前余额不足
    }
    /**
     * 送货单提柜失败-未填写提柜时间
     * @group TruckService
     */
    public function testDeliveryLoadTimeCheckFail()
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
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'load']
        )->assertStatus(422)
        ->assertSeeText("\u63d0\u67dc\u65f6\u95f4\u5fc5\u586b"); // 提柜时间必填
    }
    /**
     * 送货单送达成功
     * @group TruckService
     */
    public function testDeliveryDeliverSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'arrivedAt' => Carbon::now()->subHours(2),
            'loaded_at' => Carbon::now()->subHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_LOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'deliver','delivered_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 送货单送达失败-时间错误
     * @group TruckService
     */
    public function testDeliveryDeliveredAtFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'loaded_at' => Carbon::now()->addHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_LOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'deliver','delivered_at' => Carbon::now()]
        )->assertStatus(422)
        ->assertSeeText("\u4e4b\u540e\u7684\u4e00\u4e2a\u65e5\u671f"); // 之后的一个日期
    }
    /**
     * 送货单送达失败-未填写送达时间
     * @group TruckService
     */
    public function testDeliveryNullDeliveredAtFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'delivered_at' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_LOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'deliver']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u8f93\u5165\u9001\u8fbe\u65f6\u95f4"); // 请输入送达时间
    }
    /**
     * 送货单卸柜成功
     * @group TruckService
     */
    public function testDeliveryUnloadSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'unloaded_at' => null,
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_DELIVERED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'unload']
        )->assertStatus(200);
    }
    /**
     * 送货单还柜成功
     * @group TruckService
     */
    public function testDeliveryReturnSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'unloaded_at' => Carbon::now()->subHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_UNLOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'return', 'returned_at' => Carbon::now()]
        )->assertStatus(200);
    }
    /**
     * 送货单还柜失败-时间错误
     * @group TruckService
     */
    public function testDeliveryReturnedAtFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'unloaded_at' => Carbon::now()->addHour(),
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_UNLOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'return', 'returned_at' => Carbon::now()]
        )->assertStatus(422)
        ->assertSeeText("\u4e4b\u540e\u7684\u4e00\u4e2a\u65e5\u671f"); // 之后的一个日期
    }
    /**
     * 送货单还柜失败-未填写时间
     * @group TruckService
     */
    public function testDeliveryNullReturnedAtFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'returned_at' => null,
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_UNLOADED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'return']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u8f93\u5165\u8fd8\u67dc\u65f6\u95f4"); // 请输入还柜时间
    }
    /**
     * 送货单还柜后更新参数失败
     * @group TruckService
     */
    public function testUpdateDeliveryParamAfterReturnedFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = TruckDeliveryOrder::STATE_RETURNED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['email' => $this->faker->email()]
        )->assertStatus(422);
    }
    /**
     * 送货单完成或未扣费后更新参数失败
     * @group TruckService
     */
    public function testUpdateDeliveryParamAfterFinishedFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
            TruckDeliveryOrder::STATE_FINISHED,
            TruckDeliveryOrder::STATE_UNCHARGED
        ]);
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            [
                'email' => $this->faker->email(),
                'shipUnloadAt' => Carbon::now(),
            ]
        )->assertStatus(422);
    }
    /**
     * 送货单扣费成功
     * @group TruckService
     */
    public function testDeliveryChargeSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
            TruckDeliveryOrder::STATE_RETURNED,
            TruckDeliveryOrder::STATE_UNCHARGED,
        ]);
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(200);
        // 检查ChargeManager 生成的 ChargeDetail
        $detailCount = ChargeDetail::where('chargeable_type', TruckDeliveryOrder::class)->where('chargeable_id', $delivery->id)->count();
        // 送货单至少会有运费和车架费两项收费
        $this->assertEquals($detailCount, 2);
    }
    /**
     * 送货单扣费失败-非扣费状态
     * @group TruckService
     */
    public function testDeliveryChargeStateFail()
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
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText("Cant run event finish");
    }
    /**
     * 送货单完成失败-缺失POD
     * @group TruckService
     */
    public function testDeliveryFinishNullPodFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'pod' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_RETURNED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u4e0a\u4f20POD"); // 请上传POD
    }
    /**
     * 送货单完成失败-缺失EIR
     * @group TruckService
     */
    public function testDeliveryFinishNullEirFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create([
            'eir' => null
        ]);
        $delivery->state = TruckDeliveryOrder::STATE_RETURNED;
        $delivery->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['event' => 'finish']
        )->assertStatus(422)
        ->assertSeeText("\u8bf7\u4e0a\u4f20EIR"); // 请上传POD
    }
    /**
     * 送货单更新扣费项目-非互斥项
     * @group TruckService
     */
    public function testDeliveryAddChargeItemSuccess()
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
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => $submit]
        )->assertStatus(200);
        // 总价相等
        $delivery->refresh();
        $this->assertEquals($delivery->getPrice(), $sum);
    }
    /**
     * 送货单更新扣费项目-老参数
     * @group TruckService
     */
    public function testDeliveryAddOldChargeItemSuccess()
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
                unset($item['final_price']);
                $item['final'] = $price;
                $submit[] = $item;
                $sum = round($sum + $price, 2);
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => $submit]
        )->assertStatus(200);
        // 总价相等
        $delivery->refresh();
        $this->assertEquals($delivery->getPrice(), $sum);
    }
    /**
     * 送货单更新扣费项目失败-超重互斥
     * @group TruckService
     */
    public function testDeliveryAddMutexChargeItemFail()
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
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => $mutex]
        )->assertStatus(422)
        ->assertSeeText('\u4e0e\u5df2\u6709\u9879\u76ee\u51b2\u7a81'); // 与已有项目冲突
    }
    /**
     * 送货单更新扣费项目失败-删除车架费
     * @group TruckService
     */
    public function testDeliveryDeleteChassisFail()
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
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => [$item]]
        )->assertStatus(422)
        ->assertSeeText('\u8f66\u67b6\u8d39\u4e0d\u80fd\u5220\u9664'); // 车架费不能删除
    }
    /**
     * 送货单更新扣费项目失败-危险品与柜型不符
     * @group TruckService
     */
    public function testDeliveryAddIncorrectHazmatChargeItemFail()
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
        $query->containerStandard = $this->faker->randomElement(['20GP','40GP','40HQ','45HQ']);
        $query->save();
        $mutex = [];
        foreach (config('truck_charge_details') as $item) {
            if (
                starts_with($item['name'], $delivery->getHazmatChargeName()) &&
                substr($item['name'], -2) != $query->getContainerStd()
            ) {
                $item['amount'] = 1;
                $item['final_price'] = $item['price'];
                $mutex[] = $item;
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => $mutex]
        )->assertStatus(422)
        ->assertSeeText('\u4e0e\u67dc\u578b\u4e0d\u7b26'); // 与柜型不符
    }
    /**
     * 送货单更新扣费项目失败-超重与柜型不符
     * @group TruckService
     */
    public function testDeliveryAddIncorrectOverweightChargeItemFail()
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
        $query->containerStandard = $this->faker->randomElement(['20GP','40GP','40HQ','45HQ']);
        $query->save();
        $mutex = [];
        foreach (config('truck_charge_details') as $item) {
            if (
                starts_with($item['name'], $delivery->getOverweightChargeName()) &&
                substr($item['name'], 17, 2) != $query->getContainerStd()
            ) {
                $item['amount'] = 1;
                $item['final_price'] = $item['price'];
                $mutex[] = $item;
                break;
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => $mutex]
        )->assertStatus(422)
        ->assertSeeText('\u4e0e\u67dc\u578b\u4e0d\u7b26'); // 与柜型不符
    }
    /**
     * 送货单更新扣费项目失败-非法输入
     * @group TruckService
     */
    public function testDeliveryWrongChargeItemFail()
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
                route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
                ['chargeTable' => [$item]]
            )->assertStatus(422);
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' => 'wrongformat']
        )->assertStatus(422);
    }
    /**
     * 送货单更新扣费项目成功 - 新增
     * @group TruckService
     */
    public function testDeliveryUpdateAddChargeItemSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $submit = [];
        foreach ($query->chargeItems as $item) {
            if (empty($item['mutex'])) {
                $item['amount'] = 1;
                $price = round($item['price'], 2);
                if ($price == 0) {
                    $price = $this->faker()->randomFloat(2, 100, 200);
                }
                $item['final_price'] = $price;
                $submit[] = $item;
            }
        }
        $delivery->chargeTable = $this->faker()->randomElements($submit, count($submit) - 2);
        $delivery->checkdetails()->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' =>  $submit]
        )->assertStatus(200);
    }
    /**
     * 送货单更新扣费项目成功 - 删除
     * @group TruckService
     */
    public function testDeliveryUpdateSubChargeItemSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $submit = [];
        foreach ($query->chargeItems as $item) {
            if (empty($item['mutex'])) {
                $item['amount'] = 1;
                $price = round($item['price'], 2);
                if ($price == 0) {
                    $price = $this->faker()->randomFloat(2, 100, 200);
                }
                $item['final_price'] = $price;
                $submit[] = $item;
            }
        }
        $delivery->chargeTable = $submit;
        $delivery->checkdetails()->save();
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' =>  $this->faker()->randomElements($submit, count($submit) - 2)]
        )->assertStatus(200);
    }
    /**
     * 送货单更新扣费项目成功 - 删除
     * @group TruckService
     */
    public function testDeliveryUpdateSubChargeItemAmountSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->state = $this->faker->randomElement([
           TruckDeliveryOrder::STATE_SUBMITTED,
           TruckDeliveryOrder::STATE_APPOINTED,
           TruckDeliveryOrder::STATE_LOADED,
           TruckDeliveryOrder::STATE_DELIVERED,
           TruckDeliveryOrder::STATE_UNLOADED,
        ]);
        $query = TruckQueryOrder::find($delivery->queryId);
        $submit = [];
        foreach ($query->chargeItems as $item) {
            if (empty($item['mutex'])) {
                $item['amount'] = $this->faker->numberBetween(2, 5);
                $price = round($item['price'], 2);
                if ($price == 0) {
                    $price = $this->faker()->randomFloat(2, 100, 200);
                }
                $item['final_price'] = round($price * $item['amount'], 2);
                $submit[] = $item;
            }
        }
        $delivery->chargeTable = $submit;
        $delivery->checkdetails()->save();
        $change = [];
        foreach ($query->chargeItems as $item) {
            if (empty($item['mutex'])) {
                $item['amount'] = 1;
                $price = round($item['price'], 2);
                if ($price == 0) {
                    $price = $this->faker()->randomFloat(2, 100, 200);
                }
                $item['final_price'] = $price;
                $change[] = $item;
            }
        }
        $this->adminSignIn()->patchJson(
            route("admin.truck.deliveries.update", ['delivery' => $delivery->id]),
            ['chargeTable' =>  $change]
        )->assertStatus(200);
    }
    /**
     * 送货单详情
     * @group TruckService
     */
    public function testDeliveryShowSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->checkdetails()->save();
        $this->adminSignIn()->get(
            route("admin.truck.deliveries.show", ['delivery' => $delivery->id])
        )->assertStatus(200);
    }
    /**
     * 送货单列表查询
     * @group TruckService
     */
    public function testDeliveryListSuccess()
    {
        $params = [
            'userId' => 80000,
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

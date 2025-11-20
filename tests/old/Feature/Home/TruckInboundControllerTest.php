<?php

namespace Tests\Feature\Home;

use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OrderAddress;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\old\FeatureTestCase;

class TruckInboundControllerTest extends FeatureTestCase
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
     * 入单创建成功
     * @group TruckService
     */
    public function testCreateInboundSuccess()
    {
        $user = User::find(80000);
        $warehouse = Warehouse::query()->find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 1,
            ]);
        }
        $warehouse->has_truck_service = true;
        $warehouse->save();

        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => $this->faker->randomElement([
                    TruckInboundOrder::TYPE_FULL,
                    TruckInboundOrder::TYPE_PARTLY,
                ]),
                'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到亚马逊
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipment_id' => $this->faker->numerify("FBA#########"),
                        'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
                        'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                        'is_custom' => $this->faker->boolean(),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postal_code' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ],
                    [ // 配送到私人地址
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'tracking_number' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postal_code' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ],
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
                ]
            ]
        )->assertStatus(200);
    }
    /**
     * 入单创建成功 - 快递单无柜号
     * @group TruckService
     */
    public function testCreateInboundWithoutContainerNumberSuccess()
    {
        $user = User::find(80000);
        $warehouse = Warehouse::query()->find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 1,
                'has_truck_service' => true,
            ]);
        }
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到亚马逊
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'shipment_id' => $this->faker->numerify("FBA#########"),
                        'warehouse_code' => $this->faker->regexify('[A-Z\d]{4}'),
                        'amazon_ref' => $this->faker->regexify('[A-Z\d]{8}'),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                        'is_custom' => $this->faker->boolean(),
                        'country' => $this->faker->regexify('[A-Z]{2}'),
                        'state' => $this->faker->regexify('[A-Z]{2}'),
                        'city' => $this->faker->word(),
                        'street1' => $this->faker->sentence(),
                        'street2' => $this->faker->sentence(),
                        'postal_code' => $this->faker->regexify('\d{5,10}'),
                        'phone' => $this->faker->numerify('###########'),
                    ]
                ]
            ]
        )->assertStatus(200);
    }
    /**
     * 入单创建失败 - 未包含出单
     * @group TruckService
     */
    public function testCreateInboundWithoutOutboundFail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => []
            ]
        )->assertStatus(422)
        ->assertSeeText('\u81f3\u5c11\u9700\u8981\u5305\u542b1\u4e2a\u64cd\u4f5c\u6761\u76ee'); // 至少需要包含1个操作条目
    }
    /**
     * 入单创建失败 - 仓库不支持卡车服务
     * @group TruckService
     */
    public function testCreateInboundWithNoTruckServiceWarehouseFail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create();
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
                ]
            ]
        )->assertStatus(422)
        ->assertSeeText('\u9009\u62e9\u7684\u4ed3\u5e93\u4e0d\u652f\u6301\u5361\u8f66\u4e1a\u52a1'); //选择的仓库不支持卡车业务
    }
    /**
     * 入单创建失败 - 出单参数错误
     * @group TruckService
     */
    public function testCreateInboundWithWrongOutboundOrderFail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(-100, -1),
                        'volume' => $this->faker->randomFloat(2, 10000, 20000),
                        'actual_weight' => $this->faker->randomFloat(2, 10000, 20000),
                    ]
                ]
            ]
        )->assertStatus(422);
    }
    /**
     * 入单创建失败 - 柜号错误
     * @group TruckService
     */
    public function testCreateInboundWithWrongContainerNumberFail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => TruckInboundOrder::TYPE_FULL,
                'container_number' => $this->faker->word(),
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
                ]
            ]
        )->assertStatus(422)
        ->assertSeeText('\u586b\u5199\u7684\u67dc\u53f7\u4e0d\u6b63\u786e'); //填写的柜号不正确
    }
    /**
     * 入单创建失败 - 柜号重复
     * @group TruckService
     */
    public function testCreateInboundWithDuoContainerNumberFail()
    {
        $user = User::find(80000);
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $inbound = factory(TruckInboundOrder::class)->create();
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.store"),
            [
                'inbound_type' => $this->faker->randomElement([
                    TruckInboundOrder::TYPE_EXPRESS,
                    TruckInboundOrder::TYPE_FULL,
                    TruckInboundOrder::TYPE_PARTLY,
                ]),
                'container_number' => $inbound->container_number,
                'warehouse_id' => $warehouse->id,
                'outbound_orders' => [
                    [ // 配送到至美通
                        'outbound_type' => $this->faker->randomElement(['express','truck','hold','other']),
                        'zipto_ref' => $this->faker->numerify('BA###############'),
                        'shipping_mark' => $this->faker->regexify('[A-Z\d]{10}'),
                        'is_custom' => $this->faker->boolean(),
                        'count' => $this->faker->numberBetween(1, 10000),
                        'volume' => $this->faker->randomFloat(2, 1, 10000),
                        'actual_weight' => $this->faker->randomFloat(2, 1, 10000),
                    ]
                ]
            ]
        )->assertStatus(422)
        ->assertSeeText('\u586b\u5199\u7684\u67dc\u53f7\/\u8fd0\u5355\u53f7\u5728\u7cfb\u7edf\u4e2d\u91cd\u590d'); //填写的柜号/运单号在系统中重复
    }
    /**
     * 查看入单详情 - 成功
     * @group TruckService
     */
    public function testInboundShowSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = $outbound->inboundOrder;
        $user = $inbound->user;
        $this->signIn($user)->get(
            route("truck.inbound-orders.show", ['inbound_order' => $inbound->id]),
        )->assertStatus(200);
    }
    /**
     * 查看入单列表 - 成功
     * @group TruckService
     */
    public function testInboundListSuccess()
    {
        $user = User::find(80000);
        $params = [
            'state' => $this->faker->randomElement([
                TruckInboundOrder::STATE_DRAFT,
                TruckInboundOrder::STATE_SUBMITTED,
                TruckInboundOrder::STATE_PROCESSING,
                TruckInboundOrder::STATE_FINISHED,
                TruckInboundOrder::STATE_UNCHARGED
            ]),
            'inbound_type' => $this->faker->randomElement([
                TruckInboundOrder::TYPE_EXPRESS,
                TruckInboundOrder::TYPE_FULL,
                TruckInboundOrder::TYPE_PARTLY
            ]),
            'inbound_sn' => $this->faker->numerify('TI8###########'),
            'container_number' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'warehouse_id' => $this->faker->numerify('###########'),
            'shipping_mark' => $this->faker->regexify('[A-Z\d]{30}'),
            'orderDir' => $this->faker->randomElement(['asc','desc']),
            'orderBy' => $this->faker->randomElement(['state','created_at']),
        ];
        foreach ($params as $key => $value) {
            $this->signIn($user)->get(
                route("truck.inbound-orders.index", [$key => $value]),
            )->assertStatus(200);
        }
    }
    /**
     * 作废入单 - 成功
     * @group TruckService
     */
    public function testInboundDestroySuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.inbound-orders.destroy", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(200);
    }
    /**
     * 作废入单失败- 非草稿
     * @group TruckService
     */
    public function testInboundDestroyWithWrongStateFail()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = TruckInboundOrder::find($outbound->inbound_id);
        $inbound->state = $this->faker->randomElement([
            TruckInboundOrder::STATE_SUBMITTED,
            TruckInboundOrder::STATE_PROCESSING,
            TruckInboundOrder::STATE_FINISHED,
            TruckInboundOrder::STATE_UNCHARGED
        ]);
        $inbound->save();
        $user = User::find($outbound->user_id);
        $this->signIn($user)->deleteJson(
            route("truck.inbound-orders.destroy", ['inbound_order' => $outbound->inbound_id]),
        )->assertStatus(422)
        ->assertSeeText('\u60a8\u4e0d\u80fd\u4f5c\u5e9f\u8fd9\u4e2a\u5e93\u5185\u64cd\u4f5c\u5355'); //您不能作废这个库内操作单
    }
    /**
     * 批量创建入单
     * @group TruckService
     */
    public function testBatchCreateInboundSuccess()
    {
        $path = 'tests/old/files/test_truck_inbound_import.xlsx';
        $user = User::find(80000);
        $warehouse = Warehouse::find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
               'id' => 1,
               'has_truck_service' => true,
            ]);
        }
        $warehouse->has_truck_service = true;
        $warehouse->save();
        $this->assertFileExists($path);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.batch-store"),
            ['file' => new UploadedFile($path, 'test.xlsx')]
        )->assertStatus(200);
        // 成功导入1条入单, 4条出单
        $this->assertEquals(1, TruckInboundOrder::count());
        $this->assertEquals(4, TruckOutboundOrder::count());
    }
    /**
     * 批量创建入单失败 -仓库不支持
     * @group TruckService
     */
    public function testBatchCreateInboundWithWrongWarehouseFail()
    {
        $path = 'tests/old/files/test_truck_inbound_import.xlsx';
        $user = User::find(80000);
        $warehouse = Warehouse::find(1);
        $warehouse->has_truck_service = false;
        $warehouse->save();
        $this->assertFileExists($path);
        $this->signIn($user)->postJson(
            route("truck.inbound-orders.batch-store"),
            ['file' => new UploadedFile($path, 'test.xlsx')]
        )->assertStatus(422)
        ->assertSeeText("\u672a\u627e\u5230\u586b\u5199\u7684\u4ed3\u5e93,\u6216\u8be5\u4ed3\u5e93\u6ca1\u6709\u5361\u8f66\u4e1a\u52a1"); //未找到填写的仓库,或该仓库没有卡车业务
    }
    /**
     * 入单更新成功
     * @group TruckService
     */
    public function testUpdateInboundSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = $outbound->inboundOrder;
        $warehouse = factory(Warehouse::class)->create([
            'has_truck_service' => true,
        ]);
        $user = User::find($inbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'plan_shipping_time' => Carbon::now(),
                'actual_shipping_time' => Carbon::now(),
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'tracking_number' => $this->faker->word(),
                'warehouse_id' => $warehouse->id,
            ]
        )->assertStatus(200);
    }
    /**
     * 入单更新失败 - 非草稿
     * @group TruckService
     */
    public function testUpdateInboundWithNonDraftFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $inbound->state = $this->faker->randomElement([
            TruckInboundOrder::STATE_PROCESSING,
            TruckInboundOrder::STATE_SUBMITTED,
        ]);
        $inbound->save();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'tracking_number' => $this->faker->word(),
            ]
        )->assertStatus(422)
        ->assertSeeText("\u5df2\u63d0\u4ea4\u7684\u5e93\u5185\u64cd\u4f5c\u5355\u4e0d\u80fd\u7f16\u8f91"); //已提交的库内操作单不能编辑
    }
    /**
     * 入单更新失败 - 已完成或未扣费
     * @group TruckService
     */
    public function testUpdateInboundWithFinishFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $inbound->state = $this->faker->randomElement([
            TruckInboundOrder::STATE_FINISHED,
            TruckInboundOrder::STATE_UNCHARGED,
        ]);
        $inbound->save();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'inbound_type' => TruckInboundOrder::TYPE_EXPRESS,
                'tracking_number' => $this->faker->word(),
            ]
        )->assertStatus(422)
        ->assertSeeText("\u60a8\u4e0d\u80fd\u7f16\u8f91\u8fd9\u4e2a\u5e93\u5185\u64cd\u4f5c\u5355"); //您不能编辑这个库内操作单
    }
    /**
     * 入单更新失败 - 柜号不正确
     * @group TruckService
     */
    public function testUpdateInboundWithInvalidContainerNumberFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'inbound_type' => TruckInboundOrder::TYPE_FULL,
                'container_number' => $this->faker->word(),
            ]
        )->assertStatus(422)
        ->assertSeeText("\u586b\u5199\u7684\u67dc\u53f7\u4e0d\u6b63\u786e"); //填写的柜号不正确
    }
    /**
     * 入单更新失败 - 柜号重复
     * @group TruckService
     */
    public function testUpdateInboundWithDuoContainerNumberFail()
    {
        $preInbound = factory(TruckInboundOrder::class)->create();
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'inbound_type' => TruckInboundOrder::TYPE_FULL,
                'container_number' => $preInbound->container_number,
            ]
        )->assertStatus(422)
        ->assertSeeText("\u586b\u5199\u7684\u67dc\u53f7\/\u8fd0\u5355\u53f7\u5728\u7cfb\u7edf\u4e2d\u91cd\u590d"); //填写的柜号/运单号在系统中重复
    }
    /**
     * 入单更新失败 - 仓库不支持
     * @group TruckService
     */
    public function testUpdateInboundWithInvalidWarehouseFail()
    {
        $warehouse = factory(Warehouse::class)->create();
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find($inbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'warehouse_id' => $warehouse->id,
            ]
        )->assertStatus(422)
        ->assertSeeText("\u672a\u627e\u5230\u586b\u5199\u7684\u4ed3\u5e93,\u6216\u8be5\u4ed3\u5e93\u6ca1\u6709\u5361\u8f66\u4e1a\u52a1"); //未找到填写的仓库,或该仓库没有卡车业务
    }
    /**
     * 入单更新失败 - 非法用户
     * @group TruckService
     */
    public function testUpdateOutboundWithWrongUserFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $user = User::find(80000);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $inbound->id]),
            [
                'inbound_type' => $this->faker->word(),
            ]
        )->assertStatus(422);
    }
    /**
     * 入单更新失败 - 非法ID
     * @group TruckService
     */
    public function testUpdateOutboundWithWrongIdFail()
    {
        $user = User::find(80000);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $this->faker->numerify('########')]),
            [
                'inbound_type' => $this->faker->word(),
            ]
        )->assertStatus(422);
    }
    /**
     * 入单提交成功
     * @group TruckService
     */
    public function testUpdateOutboundSubmitSuccess()
    {
        $outbound = factory(TruckOutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $user = User::find($outbound->user_id);
        $this->signIn($user)->patchJson(
            route("truck.inbound-orders.update", ['inbound_order' => $outbound->inboundOrder->id]),
            [
                'event' => 'submit',
            ]
        )->assertStatus(200);
    }
    /**
     * 入单提交失败 - 柜号重复
     * @group TruckService
     */
    public function testSubmitOutboundWithDuoContainerNumbserFail()
    {
        $preInbound = factory(TruckInboundOrder::class)->create();
        $inbound = factory(TruckInboundOrder::class)->create();
        $outbound = factory(TruckOutboundOrder::class)->create([
            'inbound_id' => $inbound->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_type' => TruckOutboundOrder::class,
            'orderable_id' => $outbound->id,
            'phone' => $this->faker->numerify('###########'),
        ]);
        $inbound->container_number = $preInbound->container_number;
        $inbound->save();
        $this->expectExceptionMessage('填写的柜号/运单号在系统中重复');
        $inbound->runEvent('submit');
    }
    /**
     * 入单提交失败 - 空出单
     * @group TruckService
     */
    public function testSubmitOutboundWithNullOutboundFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $this->expectExceptionMessage('不能提交空的库内操作单');
        $inbound->runEvent('submit');
    }
    /**
     * 入单提交失败 - 填写的柜号不正确
     * @group TruckService
     */
    public function testSubmitOutboundWithWrongContainerNumbserFail()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $inbound->inbound_type = TruckInboundOrder::TYPE_FULL;
        $inbound->container_number = $this->faker->word();
        $inbound->save();
        $this->expectExceptionMessage('填写的柜号不正确');
        $inbound->runEvent('submit');
    }
    /**
     * 入单获取配置的费用
     * @group TruckService
     */
    public function testGetInboundChargeItemsSuccess()
    {
        $warehouseId = 1;
        $warehouse = Warehouse::find($warehouseId);
        $warehouse->has_truck_service = true;
        $warehouse->save();
        $inbound = factory(TruckInboundOrder::class)->create([
            'warehouse_id' => $warehouse->id
        ]);
        $config = config('truck_outbound_charge'); // 配置文件设置的费用
        $this->assertTrue(isset($config[$warehouseId]));
        $chargeItems = $inbound->getDefaultChargeItems();
        $nameArr = array_column($chargeItems, 'name');
        foreach ($config[$warehouseId] as $configVal) {
            $this->assertContains($configVal['name'], $nameArr);
            $idx = array_search($configVal['name'], $nameArr);
            $this->assertEquals($configVal['price'], $chargeItems[$idx]['price']);
        }
    }
    /**
     * 入单获取配置的费用失败
     * @group TruckService
     */
    public function testGetInboundChargeItemsFail()
    {
        $warehouse = factory(Warehouse::class)->create([
            'id' => 1000,
            'has_truck_service' => true,
        ]);
        $inbound = factory(TruckInboundOrder::class)->create([
            'warehouse_id' => $warehouse->id
        ]);
        $config = config('truck_outbound_charge'); // 配置文件设置的费用
        $this->assertFalse(isset($config[$warehouse->id]));
        $this->expectExceptionMessage("仓库ID：{$warehouse->id}尚未配置收费项目");
        $inbound->getDefaultChargeItems();
    }
}

<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use App\User;
use App\Jobs\ChargeJob;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScanOrderController.php
 */
// @codingStandardsIgnoreStart
class ScanOrderControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $user = User::query()->first();
        $user->balance = 1000;
        $user->credit = 1000;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * @return void
     */
    public function testUnchargedOrders()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680317820123',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680487616475',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '1',
                ),
            2 =>
                array(
                    'g' => '1680487616475',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '1',
                    'queryUserId' => '82670',
                ),
            3 =>
                array(
                    'g' => '1682385768680',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '1',
                    'queryUserId' => '82227',
                    'queryOrderId' => null,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/scan-order/uncharged
             * method = GET
             * body = [{"g":"1680317820123","perPage":"50","page":"1"},{"g":"1680487616475","perPage":"50","page":"1","warehouseId":"1"},{"g":"1680487616475","perPage":"50","page":"1","warehouseId":"1","queryUserId":"82670"},{"g":"1682385768680","perPage":"50","page":"1","warehouseId":"1","queryUserId":"82227","queryOrderId":null}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/scan-order/uncharged', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testBatchCharge()
    {
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $order = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]);
            // 发货地址
            factory(OrderAddress::class)->create([
                'orderable_id' => $order->id
            ]);
            $order->state = OutboundOrder::STATE_UNCHARGED;
            $order->save();
            $ids[] = $order->id;
        }

        $bodyList = array(
            0 =>
                array(
                    'ids' => $ids,
                    'is_from_scan' => 1,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/scan-order/batch-charge
             * method = PATCH
             * body = [{"ids":["482381770629713920","482382766923714560","482381769526611968","482381541578772480","482381514957524992","482502427086557184"],"is_from_scan":1}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/batch-charge', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $commodity = factory(Commodity::class)->create();
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $bodyList = array(
            0 =>
                array(
                    'actual_weight' => 1,
                    'actual_height' => 1,
                    'actual_length' => 1,
                    'actual_width' => 1,
                    'material_id' => null,
                    'order_items' => [
                        [
                            'barcode' => $commodity->barCode,
                            'count' => 2,
                        ],
                    ],
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdateWithPackageType()
    {
        $commodity = factory(Commodity::class)->create();
        $this->withoutExceptionHandling();
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $data = [
            'actual_weight' => 1,
            'actual_height' => 1,
            'actual_length' => 1,
            'actual_width' => 1,
            'order_items' => [
                [
                    'barcode' => $commodity->barCode,
                    'count' => 2,
                ],
            ],
        ];

        // 用户需要包材，但扫描时不提交
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $data);
        $response->assertStatus(422);
        $this->assertEquals("客户要求包材", $response->json()['message']);

        // 提交错误的包材类型
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'random',
            'type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $data['material_id'] = $material->id;
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $data);
        $response->assertStatus(422);
        $this->assertStringContainsString("包材不匹配", $response->json()['message']);

        // 提交正确的包材类型
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'BOX_XS',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);
        $data['material_id'] = $material->id;
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $data);
        $response->assertStatus(200);

        // 用户未指定包材，但是扫描时可以添加
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'package_type' => null,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'BOX_XS',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);
        $data['material_id'] = $material->id;
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $data);
        $response->assertStatus(200);

        // 老数据，需要包材，但未指定包材类型，应当可以任意选择
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'package_type' => 'package',
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'BOX_XS',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);
        $data['material_id'] = $material->id;
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $data);
        $response->assertStatus(200);
    }

    /**
     * @return void
     */
    public function testCharge()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/scan-order/482799460355805184/charge
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/charge', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testRevert()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/scan-order/483507320668688384/revert
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/revert', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 出库搜索 - 条码已修改 - 成功
     * @group BulkOutboundOrders
     */
    public function testSearchBarCodeChangedSuccess()
    {
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        $query1 = "9632085000654902070400396439357919";
        $query2 = "396439357919";
        $query3 = "396439357919";
        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'shipping_channel_key' => 'UPS_GRD',
            'tracking_no' => $query2,
            'warehouse_id' => $this->user->default_warehouse,
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $bulkCommodity,
            'count' => 1,
        ]);

        $bulkCommodity->platformBarCodes = $bulkCommodity->barCode . '-changed';
        $bulkCommodity->platformSKUs = $bulkCommodity->SKU . '-changed';
        $bulkCommodity->save();

        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();

        $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/search', [
            'query1' => $query1,
            'query2' => $query2,
            'query3' => $query3,
        ]);
        $response->assertStatus(200);
        $order = $response->json('data');
        $this->assertArrayHasKey('items', $order);
        $this->assertArrayHasKey('commodity', $order['items'][0]);

        $response->assertSee($bulkCommodity->platformBarCodes);
        $response->assertSee($bulkCommodity->platformSKUs);
        $response->assertSee('old_barCode');
        $response->assertSee('old_SKU');
    }


    /**
     * 测试在有包材的情况下，扫描订单
     */
    public function testUpdateWithMaterial()
    {
        $commodity = factory(Commodity::class)->create();

        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // 客户要求包材，但未填写包材： 422
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, []);
        $response->assertStatus(422);

        // 客户要求包材，但是选择了错误的包材，422
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'random',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, [
            'material_id' => $material->id,
        ]);
        $response->assertStatus(422);

        // 客户要求包材，选择了正确的包材，200
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'PAK_PAD_ABC',
            'type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, [
            'material_id' => $material->id,
            'actual_weight' => 100,
            'actual_length' => 100,
            'actual_width' => 100,
            'actual_height' => 100,
            'order_items' => [
                [
                    'barcode' => $commodity->barCode,
                    'count' => 2,
                ],
            ],
        ]);
        $response->assertStatus(200);
        // 断言包材写入了 订单
        $this->assertEquals($order->refresh()->package_id, $material->id);

        // 断言有包材费：
        $order->refresh();
        $this->assertNotEmpty($order->packingMaterial);
    }

    /**
     * 测试包材币种和仓库币种不匹配的情况
     */
    public function testUpdateWhileCurrencyDontmatch()
    {
        $commodity = factory(Commodity::class)->create();

        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
            'warehouse_id' => 1, // 仓库币种是USD
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // 客户要求包材，但选择的包材币种和仓库币种不匹配，422
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'PAK_PAD_ABC',
            'currency' => 'CAD',
            'type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, [
            'material_id' => $material->id,
            'actual_weight' => 100,
            'actual_length' => 100,
            'actual_width' => 100,
            'actual_height' => 100,
            'order_items' => [
                [
                    'barcode' => $commodity->barCode,
                    'count' => 2,
                ],
            ],
        ]);
        $response->assertStatus(422);
        $this->assertStringContainsString('包材不匹配，需要选择 USD 包材', $response->json('message'));
    }

    /**
     * User: Yan
     * DateTime: 2024/10/10
     * @return
     * @group testSearchQuery3
     */
    public function testSearch()
    {
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        $query1 = "9632085000654902070400396439357919";
        $query2 = "396439357919";
        $query3 = "396439357919";
        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'shipping_channel_key' => 'UPS_GRD',
            'tracking_no' => $query2,
            'warehouse_id' => $this->user->default_warehouse,
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $bulkCommodity['id'],
            'count' => 1,
        ]);

        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $bodyList = array(
            0 =>
                array(
                    'query1' => $query1,
                    'query2' => $query2,
                    'query3' => $query3,
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/search', $body);
            $response->assertStatus(200);
            $order = $response->json('data');
            $this->assertArrayHasKey('items', $order);
            $this->assertArrayHasKey('commodity', $order['items'][0]);
        }
    }

    
    /**
     * 一件代发批量扣费 - 成功
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersBatchScanSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        // 将创建的订单手动设为未扣费状态
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->expectsJobs(ChargeJob::class);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200);
    }

    /**
     * 测试批量扣费，其他进程正在处理时，应当不成功
     */
    public function testScanOrdersBatchScanWhileLock()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_TRANSFER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // 这里先获得锁，这样让后面请求无法获得锁
        $lock = Cache::lock($order->orderId . "_charging");
        $lock->get();

        // 将创建的订单手动设为未扣费状态
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->doesntExpectJobs(ChargeJob::class);
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        );
        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('data.fail'));

        // 订单状态不会变化
        $this->assertEquals(OutboundOrder::STATE_UNCHARGED, $order->refresh()->state);
    }

    /**
     * 批量扣费 显性校验
     * @group outbound-validation
     */
    public function testScanOrdersValidation()
    {
        // 非整数类型的 ID
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => ['invalid-string']
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 必须是个整数',
            ]);

        // 小于 1 的 ID
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => [0]
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 的最小长度为 1 位',
            ]);

        // 无效的 Snowflake ID
        $invalidSnowflakeId = 'abc123';
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => [$invalidSnowflakeId]
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids.0 必须是个整数',
            ]);

        // 5. 测试空的 ids
        $response = $this->adminSignIn()
            ->patchJson(route('admin.scan-order.batch-charge'), [
                'ids' => []
            ]);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'ids 字段必须填写',
            ]);
    }


    /**
     * @return void
     * 测试几何扫描出库 -成功
     * @group OutboundOrdersGeometry
     */
    public function testScanOrdersIsUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        $commodity = factory(Commodity::class)->create();

        $orderItem = factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.updateGeometryScan', ['id' => $order->id]),
        );
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '没有接收到扫描的产品信息。',
        ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.updateGeometryScan', [
                'id' => $order->id
            ]),
            [
                'order_items' => [
                    [
                        'count' => 1,
                    ],
                ],
            ]
        );
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '提交扫描的产品信息不完整。',
        ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.updateGeometryScan', [
                'id' => $order->id
            ]),
            [
                'order_items' => [
                    [
                        'barcode' => 'shuaiqidezpc',
                        'count' => 1,
                    ],
                ],
            ]
        );
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '条码[shuaiqidezpc]的商品不存在，请确认是否扫描正确。',
        ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.updateGeometryScan', [
                'id' => $order->id
            ]),
            [
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
            ]
        );
        $response->assertOk();
        // 需要验证一下出库单状态
        $order->refresh();
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_MEASUREMENT, $order->state);
    }


    /**
     * 当渠道有 体积重时 ，扫描出库必填长宽高
     */
    public function testScanOrdersUpdateWhileVolumeWeight()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'FedEx_GRD_LARGE', // 渠道有 体积重
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', [
                'id' => $order->id,
                'actual_weight' => 100,
            ]),
        );
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '订单渠道为 FedEx_GRD_LARGE ，需提交长宽高',
        ]);
    }

    /**
     * 订单出库更新 - 尺寸只填写部分，应当默认长宽高为0
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateWithPartialDimensions()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'PAC_SS', // 渠道没有体积重
        ]);

        $commodity = factory(Commodity::class)->create();
        $orderItem = factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        $weight = $this->faker->numberBetween(10, 50);
        $length = $this->faker->numberBetween(50, 100);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $weight,
                'actual_length' => $length,
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        );
        $response->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->actual_weight, $weight);

        // 尺寸只提交了长度，则尺寸应当都为null
        $this->assertEquals($order->actual_length, null);
        $this->assertEquals($order->actual_width, null);
        $this->assertEquals($order->actual_height, null);
    }

    /**
     * 订单出库更新 - 尺寸 和 重量 都更新成功
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }
        $commodity = factory(Commodity::class)->create();
        $orderItem = factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);

        $weight = $this->faker->numberBetween(10, 50);
        // 刻意长宽高以此递减，这样方便断言，不然会被 修正长宽高的逻辑 修正
        $length = $this->faker->numberBetween(50, 100);
        $width = $this->faker->numberBetween(30, 50);
        $height = $this->faker->numberBetween(1, 30);


        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $weight,
                'actual_length' => $length,
                'actual_width' => $width,
                'actual_height' => $height,
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        )->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->actual_weight, $weight);
        $this->assertEquals($order->actual_length, $length);
        $this->assertEquals($order->actual_width, $width);
        $this->assertEquals($order->actual_height, $height);
    }

    /**
     * 订单出库更新 - 成功且更新机器人作业
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateMarkOrderJobSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $commodity = factory(Commodity::class)->create();
        factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        // 拣货作业
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'state' => RobotOrderJobTask::STATE_SCANNED
        ]);
        // 切换作业状态为已扫描
        $robotTask->job->checkTaskScaned();

        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => $this->faker->numberBetween(10, 50),
                'actual_width' => $this->faker->numberBetween(10, 50),
                'actual_height' => $this->faker->numberBetween(1, 10),
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        )->assertStatus(200);
        // 拣货作业状态更新
        $this->assertEquals(RobotOrderJob::STATE_OUTBOUND, $robotTask->job->refresh()->state);
        $this->assertEquals(RobotOrderJobTask::STATE_OUTBOUND, $robotTask->refresh()->state);
    }

    /**
     * 小包出库更新 - 成功且更新混合拣货作业
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateMarkHybridPickingOrderJobSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class, 1)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        // 拣货作业
        $robotTask = factory(HybridPickingOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'state' => HybridPickingOrderJobTask::STATE_SCANNED
        ]);
        // 切换作业状态为已扫描
        $robotTask->job->checkTaskScaned();

        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => $this->faker->numberBetween(10, 50),
                'actual_width' => $this->faker->numberBetween(10, 50),
                'actual_height' => $this->faker->numberBetween(1, 10),
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        )->assertStatus(200);
        // 拣货作业状态更新
        $this->assertEquals(HybridPickingOrderJob::STATE_OUTBOUND, $robotTask->job->refresh()->state);
        $this->assertEquals(HybridPickingOrderJobTask::STATE_OUTBOUND, $robotTask->refresh()->state);
    }

    /**
     * 小包出库更新 - 失败，实际长宽高不是数字
     * @group OutboundOrders
     * @group outbound-validation
     */
    public function testScanOrdersUpdateFailedWithWrongDimensions()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $dimensions = [1, 2, 'a'];
        // shuffle($dimensions);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => $this->faker->numberBetween(10, 50),
                'actual_length' => array_pop($dimensions),
                'actual_width' => array_pop($dimensions),
                'actual_height' => array_pop($dimensions),
            ]
        )->assertStatus(400)->assertSee('\u51fa\u5e93\u957f\u5ea6\u5fc5\u987b\u662f\u6570\u5b57'); // 出库高度 必须是数字
    }


    /**
     * 小包出库批量出库失败 - 出库单扣费中
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithChargingStateFail(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $order->state = OutboundOrder::STATE_CHARGING;
        $order->save();
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200)
            ->assertJsonFragment(['fail' => 1]);
    }

    /**
     * 出库批量出库失败 - 出库单状态不正确
     * @group OutboundOrders
     */
    public function testScanOrdersBatchScanWithWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.batch-charge'),
            ['ids' => [$order->id]]
        )->assertStatus(200)
            ->assertJsonFragment(['fail' => 1]);
    }

    /**
     * @group remove-like
     */
    public function testUnchargedOrdersSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();

        $response = $this->adminSignIn()->get(
            route('admin.scan-order.uncharged', ['queryOrderId' => $order->orderId])
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
    }

    /**
     * 扫描出库撤销 - 成功
     * @group OutboundOrders
     */
    public function testScanOrdersRevertSuccess()
    {
        // 先测试 扫描订单的 revert
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'actual_weight' => $this->faker->numberBetween(100, 50000),
            'actual_length' => $this->faker->numberBetween(10, 100),
            'actual_width' => $this->faker->numberBetween(10, 100),
            'actual_height' => $this->faker->numberBetween(10, 100),
            'scan_order_at' => Carbon::now(),
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->assertNotNull($order->scan_order_at);
        $this->assertNotNull($order->actual_weight);
        $this->assertNotNull($order->actual_length);
        $this->assertNotNull($order->actual_width);
        $this->assertNotNull($order->actual_height);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.revert', ['id' => $order->id]),
        )->assertStatus(200);
        $order->refresh();
        // 订单状态回到已清点
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->state);
        // 清空扫描时间
        $this->assertNull($order->scan_order_at);
        // 清空扫描时填写的实重实长实宽实高
        $this->assertNull($order->actual_weight);
        $this->assertNull($order->actual_length);
        $this->assertNull($order->actual_width);
        $this->assertNull($order->actual_height);

        // 测试 批量中转 订单的 revert
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'scan_order_at' => Carbon::now()
        ]);
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $this->adminSignIn()->patchJson(
            route('admin.scan-order.revert', ['id' => $order->id]),
        )->assertStatus(200);
        $order->refresh();
        // 订单状态回到等待发货
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SHIP, $order->state);
    }

    /**
     * 添加包材 成功
     * @return void
     * @group outbound-validation
     */
    public function testApplyPackingMaterialValidation()
    {
        $material = factory(PackingMaterial::class)->create([
            'charge' => 10.0,
            'height' => 10,
            'width' => 10,
            'length' => 10,
        ]);

        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $response = $this->adminSignIn()->json(
            'PATCH',
            route('admin.scan-order.apply-packing-material', ['id' => $order->id]),
            [
                'material_id' => $material->id,
            ]
        );
        $response->assertStatus(200);

        // 检查订单是否更新
        $updatedOrder = $order->fresh();
        $this->assertEquals($material->charge, $updatedOrder->packing_charge);
        $this->assertEquals($material->height, $updatedOrder->actual_height);
        $this->assertEquals($material->width, $updatedOrder->actual_width);
        $this->assertEquals($material->length, $updatedOrder->actual_length);
        $this->assertEquals('cm', $updatedOrder->dimension_unit);
    }

    /**
     * 物流渠道转换 - 成功
     * @group OutboundOrders
     */
    public function testShippingChannelTransformSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'shipping_channel_key' => 'ZIPTO_EXP'
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'weight' => 449,
            'length' => 5,
            'width' => 5,
            'height' => 1,
        ]);

        factory(OrderItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'orderable_id' => $order->id,
        ]);


        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => $order->id,
                'actual_weight' => 450,
                'actual_length' => 20,
                'actual_width' => 30,
                'actual_height' => 40,
            ]
        );

        $response->assertStatus(200);
        $this->assertArrayHasKey('data', $response->json());
        $this->assertArrayHasKey('origin_shipping_channel', $response->json('data'));
        $this->assertArrayHasKey('charge_shipping_channel', $response->json('data'));
        $this->assertNotEquals($response->json('data')['origin_shipping_channel'], $response->json('data')['charge_shipping_channel']);
        $this->assertEquals('ZIPTO_EXP', $response->json('data')['origin_shipping_channel']);
        $this->assertEquals('ZIPTO_EXP_PLUS', $response->json('data')['charge_shipping_channel']);
    }

    /**
     * 物流渠道转换 - 订单不存在
     * @group OutboundOrders
     */
    public function testShippingChannelTransformOrderNotFound()
    {
        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => 999999,
                'actual_weight' => 10,
                'actual_length' => 20,
                'actual_width' => 30,
                'actual_height' => 40
            ]
        );

        $response->assertStatus(422);
        $this->assertStringContainsString('未找到订单记录', $response->json('message'));
    }

    /**
     * 物流渠道转换 - 非一件代发订单
     * @group OutboundOrders
     */
    public function testShippingChannelTransformNotOutboundOrder()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL
        ]);

        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => $order->id,
                'actual_weight' => 10,
                'actual_length' => 20,
                'actual_width' => 30,
                'actual_height' => 40
            ]
        );

        $response->assertStatus(422);
        $this->assertStringContainsString('仅一件代发订单支持渠道转换', $response->json('message'));
    }

    /**
     * 物流渠道转换 - 参数验证失败
     * @group OutboundOrders
     */
    public function testShippingChannelTransformValidationFailed()
    {

        $response = $this->adminSignIn()->postJson(
            route('admin.scan-order.shipping-channel-transform'),
            [
                'id' => 1,
                'actual_weight' => 'invalid',
                'actual_length' => 'invalid',
                'actual_width' => 'invalid',
                'actual_height' => 'invalid',
                'postal_code' => '12345'
            ]
        );

        $response->assertStatus(400);
    }

    /**
     * single 订单出库，应该不能提交 尺寸 和 重量
     */
    public function testUpdateSingleOrderWithLengthAndWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // single 订单， 含一个商品
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        $order->changeState(OutboundOrder::STATE_SORTED);

        // 如果提交了重量 尺寸，应当能抛出异常
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => 1,
                'actual_length' => 1,
                'actual_width' => 1,
                'actual_height' => 1,
            ]
        );
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('该订单为 single 单，无需提交重量', $message);

        // 没有提交尺寸重量，请求成功
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => null,
                'actual_length' => null,
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
            ]
        );
        if ($response->status() != 200) {
            print_r($response->json());
        }
        $response->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->state, OutboundOrder::STATE_UNCHARGED);
    }


    /**
     * single 订单 + box 包材： 实际尺寸使用包材尺寸，实际重量使用产品重+包材重；
     */
    public function testUpdateSingleWithBox()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'package_type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // single 订单， 含一个商品
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $order->changeState(OutboundOrder::STATE_SORTED);

        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'BOX_XS',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);


        // 没有提交尺寸重量，请求成功
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => null,
                'actual_length' => null,
                'material_id' => $material->id,
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
            ]
        );
        $response->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->state, OutboundOrder::STATE_UNCHARGED);

        // 验证，实际尺寸为包材的尺寸， 重量为 包材重量 + 产品重
        $this->assertEquals($order->weight, $material->weight + $commodity->weight);
        $this->assertEquals($order->length, $material->length);
        $this->assertEquals($order->width, $material->width);
        $this->assertEquals($order->height, $material->height);
    }


    /**
     * single 订单 + 非 box 包材： 实际尺寸使用产品尺寸，实际重量使用产品重+包材重；
     */
    public function testUpdateSingleWithNonBox()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'package_type' => OutboundOrder::PACKAGE_TYPE_CUSTOM,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }

        // single 订单， 含一个商品
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $order->changeState(OutboundOrder::STATE_SORTED);

        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'ABCD',
            'type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]); // 非box包材

        // 这里要重置一下订单类型， 不然根据items 获取订单产品信息会报错
        $order = $order->isSmallOrder() ?
            OutboundOrder::query()->find($order->id) :
            OutboundOrder::query()->find($order->id);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => null,
                'actual_length' => null,
                'material_id' => $material->id,
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
            ]
        );
        $response->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->state, OutboundOrder::STATE_UNCHARGED);

        // 验证，实际尺寸使用产品尺寸，实际重量使用产品重+包材重；
        $this->assertEquals($order->weight, $material->weight + $commodity->weight);
        $this->assertEquals($order->length, $commodity->length);
        $this->assertEquals($order->width, $commodity->width);
        $this->assertEquals($order->height, $commodity->height);
    }

    public function testUpdateSingleWithoutMaterial()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }
        // single 订单， 含一个商品
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $order->changeState(OutboundOrder::STATE_SORTED);

        // 这里要重置一下订单类型， 不然根据items 获取订单产品信息会报错
        $order = $order->isSmallOrder() ?
            OutboundOrder::query()->find($order->id) :
            OutboundOrder::query()->find($order->id);

        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 1,
                    ],
                ],
            ]
        );
        $response->assertStatus(200);
        $order->refresh();
        $this->assertEquals($order->state, OutboundOrder::STATE_UNCHARGED);

        // 无包材，则按照 产品的 尺寸和重量 来计算
        $this->assertEquals($order->weight, $commodity->weight);
        $this->assertEquals($order->length, $commodity->length);
        $this->assertEquals($order->width, $commodity->width);
        $this->assertEquals($order->height, $commodity->height);
    }


    /**
     * 测试非single单，有包材 但没提交 尺寸，应该按照包材的尺寸
     * https://github.com/zipto/backend-app/issues/4198#issuecomment-2861734605
     */
    public function testUpdateSingleWithMaterialButNotLength()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
                OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]),
            'shipping_channel_key' => 'PAC_SS',
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
            $order->bill_third_party_account = 12345;
            $order->bill_third_party_postal_code = 12345;
            $order->save();
        }
        // single 订单， 含一个商品
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        $order->changeState(OutboundOrder::STATE_SORTED);
        $material = factory(PackingMaterial::class)->create([
            'barcode' => 'BOX_XS',
            'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);

        // 这里要重置一下订单类型， 不然根据items 获取订单产品信息会报错
        $order = $order->isSmallOrder() ?
            OutboundOrder::query()->find($order->id) :
            OutboundOrder::query()->find($order->id);

        // 非single单：没有提交尺寸，但有提交包材
        $response = $this->adminSignIn()->patchJson(
            route('admin.scan-order.update', ['id' => $order->id]),
            [
                'actual_weight' => null,
                'actual_length' => null,
                'material_id' => $material->id,
                'order_items' => [
                    [
                        'barcode' => $commodity->barCode,
                        'count' => 2,
                    ],
                ],
            ]
        );

        $response->assertStatus(200);

        $order->refresh();
        $this->assertEquals($order->state, OutboundOrder::STATE_UNCHARGED);

        // 应当包材的尺寸来计算
        $this->assertEquals($order->length, $material->length);
        $this->assertEquals($order->width, $material->width);
        $this->assertEquals($order->height, $material->height);
    }

}
// @codingStandardsIgnoreEnd

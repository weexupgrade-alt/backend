<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScanOrderController.php
 */
// @codingStandardsIgnoreStart
class ScanOrderControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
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
        $material = factory(PackingMaterial::class)->create(['barcode' => 'random']);
        $data['material_id'] = $material->id;
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $data);
        $response->assertStatus(422);
        $this->assertStringContainsString("包材不匹配", $response->json()['message']);

        // 提交正确的包材类型
        $material = factory(PackingMaterial::class)->create(['barcode' => 'BOX_XS']);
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
        $material = factory(PackingMaterial::class)->create(['barcode' => 'BOX_XS']);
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
        $material = factory(PackingMaterial::class)->create(['barcode' => 'BOX_XS']);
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
        $material = factory(PackingMaterial::class)->create(['barcode' => 'random']);
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, [
            'material_id' => $material->id,
        ]);
        $response->assertStatus(422);

        // 客户要求包材，选择了正确的包材，200
        $material = factory(PackingMaterial::class)->create(['barcode' => 'PAK_PAD_ABC']);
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
        $material = factory(PackingMaterial::class)->create(['barcode' => 'PAK_PAD_ABC', 'currency' => 'CAD']);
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

}
// @codingStandardsIgnoreEnd

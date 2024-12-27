<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\OrderAddress;
use App\OutboundOrder;
use App\PackingMaterial;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScanOrderController.php
 */
class ScanOrderControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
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
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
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
                    'actual_height' => null,
                    'actual_length' => null,
                    'actual_width' => null,
                    'material_id' => null,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/scan-order/482381770629713920
             * method = PATCH
             * body = [{"actual_weight":null,"actual_height":null,"actual_length":null,"actual_width":null,"material_id":null}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdateWithPackageType()
    {
        $this->withoutExceptionHandling();
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BOX,
            'is_package' => true,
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
            'is_package' => false,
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
            'is_package' => true,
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
     * @return void
     */
    public function testUpdateCanTransformPackageChannel()
    {
        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);

        $orders = [];
        $channels = [
            'DHL_EC_EXP'        => 400,
            'DHL_EC_EXP_PLUS'   => 500,
            'ZIPTO_EXP'         => 400,
            'ZIPTO_EXP_PLUS'    => 500
        ];
        foreach ($channels as $channnel => $actual_weight) {
            $order = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'shipping_channel_key' => $channnel,
            ]);
            // 发货地址
            factory(OrderAddress::class)->create([
                'orderable_id' => $order->id
            ]);
            $order->changeState(OutboundOrder::STATE_SORTED);
            $order->actual_weight = $actual_weight;
            $orders[] = $order;
        }

        foreach ($orders as $order) {
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, [
                'actual_weight' => $order->actual_weight,
                'actual_height' => null,
                'actual_length' => null,
                'actual_width' => null,
                'material_id' => null,
            ]);
            $response->assertStatus(200);
        }
    }
}

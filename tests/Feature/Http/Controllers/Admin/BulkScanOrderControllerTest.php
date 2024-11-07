<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\Commodity;
use App\CommodityPlan;
use App\OutboundOrder;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkScanOrderController.php
 */
class BulkScanOrderControllerTest extends FeatureTestCase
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
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order->state = BulkOutboundOrder::STATE_SORTED;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'tracking_no' => $query1,
            'tracking_no' => $query2,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'query1' => $query1,
                    'query2' => $query2,
                    'query3' => $query3,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/outbound-orders/search
             * method = GET
             * body = [{"query1":"9632085000654902070400396439357919","query2":"396439357919"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/outbound-orders/search', $body);
            $response->assertStatus(200);
            $order = $response->json('data');
            $this->assertArrayHasKey('items', $order);
            $this->assertArrayHasKey('commodity', $order['items'][0]);
        }
    }

    public function testBatchCharge()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_SORTED;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ids' =>
                        array(
                            0 => $order->id,
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scan-order/batch-charge
             * method = PATCH
             * body = [{"ids":["482355997709570048"]}]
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
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scan-order/482355997709570048
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testRevert()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_UNCHARGED;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scan-order/483442500451831808/revert
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/revert', $body);
            $response->assertStatus(200);
            $order = BulkOutboundOrder::find($order->id);
            $this->assertEquals(BulkOutboundOrder::STATE_SORTED, $order->state);
        }
    }

    /**
     * 测试在有包材的情况下，扫描订单
     */
    public function testUpdateWithMaterial()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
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
        ]);
        $response->assertStatus(200);
        // 断言包材写入了 box
        $box->refresh();
        $this->assertEquals($box->packing_material_id, $material->id);

        // 断言有包材费：
        $order->refresh();
        $this->assertEquals("包材费", $order->price_table['items'][1]['name']);
        $this->assertEquals($material->charge, $order->price_table['items'][1]['base']);
    }


    /**
     * 大宗出库搜索 - 条码已修改 - 成功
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
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'UPS_GRD',
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $bulkCommodity->platformBarCodes = $bulkCommodity->barCode . '-changed';
        $bulkCommodity->platformSKUs = $bulkCommodity->SKU . '-changed';
        $bulkCommodity->save();


        $order->state = BulkOutboundOrder::STATE_SORTED;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'tracking_no' => $query1,
            'tracking_no' => $query2,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);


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

    public function testCharge()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);

        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/charge');
        $response->assertStatus(200);
    }
}

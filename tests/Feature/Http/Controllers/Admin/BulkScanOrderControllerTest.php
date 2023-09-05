<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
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
        $this->mockUserPanel([]);
    }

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
        $order = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'tracking_no' => $query1,
            'tracking_no' => $query2,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'query1' => $query1,
                    'query2' => $query2,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scan-order/search
             * method = GET
             * body = [{"query1":"9632085000654902070400396439357919","query2":"396439357919"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-scan-order/search', $body);
            $response->assertStatus(200);
        }
    }

    public function testBatchCharge()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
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
            $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-scan-order/batch-charge', $body);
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
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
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
            $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-scan-order/' . $order->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testRevert()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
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
            $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-scan-order/' . $order->id . '/revert', $body);
            $response->assertStatus(200);
        }
    }
}

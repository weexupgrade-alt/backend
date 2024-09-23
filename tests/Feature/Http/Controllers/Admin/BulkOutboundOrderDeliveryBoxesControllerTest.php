<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Commodity;
use App\OrderAddress;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkOutboundOrderDeliveryBoxesController.php
 */
class BulkOutboundOrderDeliveryBoxesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
    }

    public function testUploadTracking()
    {
        $trackIngNumber = "B828372303300021";
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_FINISHED
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'tracking_no' => $trackIngNumber,
            'delivery_id' => $bulkOutboundOrderDelivery->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_no' => $trackIngNumber,
                    'label_image_url' => null,
                    'base_shipping_charge' => null,
                    'weight' => 153.8,
                    'packing_material_id' => null,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-order-delivery-boxes/481878315712516096/upload-tracking
             * method = PATCH
             * body = [{"tracking_no":"B828372303300021","label_image_url":null,"base_shipping_charge":null,"weight":153.8,"packing_material_id":null}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id . '/upload-tracking', $body);
            $response->assertStatus(200);
        }
    }

    public function testStore()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);

        $bulkCommodity = factory(Commodity::class)->create();
        $weight = 220;
        $bodyList = array(
            0 =>
                array(
                    'box' =>
                        array(
                            'id' => null,
                            'packing_material_id' => null,
                            'weight' => $weight,
                            'type' => 'box',
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'commodity_id' => $bulkCommodity->id,
                                            'count' => 1,
                                        ),
                                ),
                        ),
                    'delivery_id' => $bulkOutboundOrderDelivery->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-delivery-boxes
             * method = POST
             * body = [{"box":{"id":null,"packing_material_id":null,"weight":220,"type":"box","items":[{"commodity_id":"382080416233951232","count":1}]},"delivery_id":"483523608023535616"}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/delivery-boxes', $body);
            $response->assertStatus(200);

            // 断言这个成功写入的box,其 weight 就等于传递的值，也就是没有都是g,未经转换为lb
            $this->assertDatabaseHas('bulk_outbound_order_delivery_boxes', [
                'delivery_id' => $bulkOutboundOrderDelivery->id,
                'weight' => $weight
            ]);
        }
    }

    public function testUpdate()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'box' =>
                        array(
                            'id' => $bulkOutboundOrderDeliveryBox->id,
                            'packing_material_id' => null,
                            'weight' => 17.6,
                            'type' => 'box',
                            'delivery_id' => $bulkOutboundOrderDelivery->id,
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'commodity_id' => $bulkCommodity->id,
                                            'count' => 3,
                                        ),
                                ),
                        ),
                    'delivery_id' => $bulkOutboundOrderDelivery->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-delivery-boxes/492159185044246528
             * method = PATCH
             * body = [{"box":{"id":"492159185044246528","packing_material_id":null,"weight":17.6,"type":"box","delivery_id":"492150137867603968","items":[{"commodity_id":"492148008264273920","count":3}]},"delivery_id":"492150137867603968"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/delivery-boxes/{bulk_delivery_box}', $body);
            $response->assertStatus(200);
        }
    }

    public function testDestroy()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bodyList = array(
            0 =>
                array(
                    'delivery_id' => $bulkOutboundOrderDelivery->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-delivery-boxes/483873504664621056
             * method = DELETE
             * body = [{"delivery_id":"483842459768590336"}]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrderDelivery->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testDeleteAllBox()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-delivery-boxes/483563243789488128/delete-all
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrderDelivery->id . '/delete-all', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试分箱规则：1，重量必填，2，箱子类型为 box
     */
    public function testStoreValidate()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => 80000
        ]);
        $response = $this->adminSignIn()->json('POST', 'admin/delivery-boxes', [
            'box' => [
                'id' => null,
                'packing_material_id' => null,
                'weight' => 220,
                'items' => [
                    [
                        'commodity_id' => $bulkCommodity->id,
                        'count' => 1,
                    ]
                ],
            ],
            'delivery_id' => $bulkOutboundOrderDelivery->id,
        ]);
        $response->assertStatus(200);
        // 断言箱子类型为 box
        $box = $bulkOutboundOrderDelivery->boxes->first();
        $this->assertEquals($box['type'], 'box');


        $bulkOutboundOrder2 = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery2 = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder2->id
        ]);

        // 测试可以不传重量
        $this->adminSignIn()->json('POST', 'admin/delivery-boxes', [
            'box' => [
                'id' => null,
                'packing_material_id' => null,
                'items' => [
                    [
                        'commodity_id' => $bulkCommodity->id,
                        'count' => 1,
                    ]
                ],
            ],
            'delivery_id' => $bulkOutboundOrderDelivery2->id,
        ])->assertOk();

        $bulkOutboundOrder3 = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDelivery3 = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder3->id
        ]);

        // 测试传了重量，但是小于等于0
        $this->adminSignIn()->json('POST', 'admin/delivery-boxes', [
            'box' => [
                'id' => null,
                'packing_material_id' => null,
                'items' => [
                    [
                        'commodity_id' => $bulkCommodity->id,
                        'count' => 1,
                    ]
                ],
                'weight' => 0,
            ],
            'delivery_id' => $bulkOutboundOrderDelivery3->id,
        ])->assertStatus(422);
    }

    public function testBoxGetLabel()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
            'state' => BulkOutboundOrder::STATE_FINISHED,
            'user_id' => 80000,
        ]);
        $bulkOutboundOrderDelivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrderDelivery->id,
            'orderable_type' => BulkOutboundOrderDelivery::class,
        ]);

        $bulkOutboundOrderDeliveryBox = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $bulkOutboundOrderDelivery->id,
        ]);
        $response = $this->adminSignIn()->json('POST', 'admin/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id . '/get-label');
        $response->assertStatus(200);
    }
}

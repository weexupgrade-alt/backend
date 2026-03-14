<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkOutboundOrderDeliveryBoxesController.php
 */
class OutboundOrderDeliveryBoxesControllerTest extends FeatureTestCase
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
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderBox::class)->create([
            'tracking_no' => $trackIngNumber,
            'order_id' => $bulkOutboundOrder->id
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_no' => $trackIngNumber,
                    'label_image_url' => '/label-of-pdfs/ignore-label-test.png',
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

        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-outbound-order-delivery-boxes/481878315712516096/upload-tracking
             * method = PATCH
             * body = [{"tracking_no":"B828372303300021","label_image_url":null,"base_shipping_charge":null,"weight":153.8,"packing_material_id":null}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id . '/upload-tracking', $body);
            $response->assertStatus(200);
        }

        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id + 1 . '/upload-tracking', []);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => 'box 不存在，请核对',
            'code' => 400
        ]);

        $response = $this->adminSignIn()->json('PATCH', 'admin/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id . '/upload-tracking', [
            'tracking_no' => 'Q#$#$#Q$#'
        ]);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '跟踪号只能是数字或字母的组合',
            'code' => 400
        ]);
    }

    public function testStoreSuccess()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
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
                    'order_id' => $bulkOutboundOrder->id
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
            $this->assertDatabaseHas('outbound_order_boxes', [
                'order_id' => $bulkOutboundOrder->id,
                'weight' => $weight
            ]);
        }
    }

    public function testUpdate()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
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
                            'order_id' => $bulkOutboundOrder->id,
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'commodity_id' => $bulkCommodity->id,
                                            'count' => 3,
                                        ),
                                ),
                        ),
                    'order_id' => $bulkOutboundOrder->id
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('PATCH', 'admin/delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id, $body);
            $response->assertStatus(200);
        }

        // 箱子不存在
        $response = $this->adminSignIn()->json('PATCH', 'admin/delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id + 1, $bodyList[0]);
        $response->assertStatus(400);
        $response->assertExactJson([
           'message' => 'box 不存在，请核对',
            'code' => 400
        ]);

        // 订单不存在
        $bodyList[0]['order_id'] = $bulkOutboundOrder->id + 1;
        $response = $this->adminSignIn()->json('PATCH', 'admin/delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id, $bodyList[0]);
        $response->assertStatus(400);
        $response->assertExactJson([
           'message' => '订单不存在',
            'code' => 400
        ]);
    }

    public function testDestroy()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);

        $bodyList = array(
            0 =>
                array(
                    'order_id' => $bulkOutboundOrder->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-delivery-boxes/483873504664621056
             * method = DELETE
             * body = [{"delivery_id":"483842459768590336"}]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id, $body);
            $response->assertStatus(200);

            // box 不存在
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id + 1);
            $response->assertStatus(400)
            ->assertExactJson([
              'message' => 'box 不存在，请核对',
                'code' => 400
            ]);
        }
    }

    public function testDeleteAllBox()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => OutboundOrder::TYPE_TRANSFER,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-delivery-boxes/483563243789488128/delete-all
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrder->id . '/delete-all', $body);
            $response->assertStatus(200);

            // 找不到订单
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrder->id + 1 . '/delete-all', $body);
            $response->assertStatus(400)
            ->assertExactJson([
             'message' => '找不到订单',
                'code' => 400
            ]);

            // 一件代发订单不能删除箱子
            $bulkOutboundOrder->order_type = OutboundOrder::TYPE_OUTBOUND_ORDER;
            $bulkOutboundOrder->save();
            $response = $this->adminSignIn()->json('DELETE', 'admin/delivery-boxes/' . $bulkOutboundOrder->id . '/delete-all', $body);
            $response->assertStatus(400)
            ->assertExactJson([
            'message' => '一件代发订单不能删除箱子',
                'code' => 400
            ]);
        }
    }

    /**
     * 测试分箱规则：1，重量必填，2，箱子类型为 box
     */
    public function testStoreValidate()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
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
            'order_id' => $bulkOutboundOrder->id
        ]);
        $response->assertStatus(200);
        // 断言箱子类型为 box
        $box = $bulkOutboundOrder->boxes->first();
        $this->assertEquals($box['type'], 'box');


        $bulkOutboundOrder2 = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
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
            'order_id' => $bulkOutboundOrder2->id
        ])->assertOk();

        $bulkOutboundOrder3 = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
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
            'order_id' => $bulkOutboundOrder3->id,
        ])->assertStatus(400)
        ->assertExactJson([
           'message' => '请填写正确的箱子重量',
            'code' => 400
        ]);

        $this->adminSignIn()->json('POST', 'admin/delivery-boxes', [
            'box' => [
                'id' => null,
                'packing_material_id' => null,
                'items' => [],
                'weight' => 10,
            ],
            'order_id' => $bulkOutboundOrder3->id,
        ])->assertStatus(400)
        ->assertExactJson([
            'message' => '请选择箱内商品',
            'code' => 400
        ]);

        // 测试用户受限
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
            'status' => 'disabled',
        ]);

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
            'order_id' => $bulkOutboundOrder3->id
        ])->assertStatus(400)
        ->assertExactJson([
           'message' => '该用户还有欠费账单，无法分箱',
            'code' => 400
        ]);

        // 测试订单不存在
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
            'order_id' => $bulkOutboundOrder3->id + 1
        ])->assertStatus(400)
        ->assertExactJson([
           'message' => '订单不存在',
            'code' => 400
        ]);
    }

    public function testBoxGetLabel()
    {
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id
        ]);
        $response = $this->adminSignIn()->json('POST', 'admin/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id . '/get-label');
        // note: 需要 mock 物流渠道，否则会报错
//        $response->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd

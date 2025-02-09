<?php

namespace Tests\Feature\Home;

use Tests\FeatureTestCase;

class BulkOutboundOrderDeliveryTest extends FeatureTestCase
{
    /**
     * 创建大宗订单时，只能创建一个发货单
     * @deprecated 现在没有 delivery 这一层了，也就只有一个发货单了
     */
//    public function testCouldNotCreateMultiDelivery()
//    {
////        $this->hostUserLoginBefore();
////        $response = $this->postJson('/home/outbound-orders', [
////            'orderType' => 'transfer',
////            'isTransport' => false,
////            'deliveries' => [
////                [
////                    '_id' => 'nWoZmc',
////                    'commodities' => [
////                        [
////                            'count' => 1,
////                            'id' => '479198922531803136'
////                        ]
////                    ],
////                    'boxes' => [],
////                    'formData' => [
////                        'consigneeAddress' => [
////                        ],
////                        'sub_box_type' => false,
////                        'warehouse_code' => 'DPX1'
////                    ]
////                ],
////                [
////                    '_id' => '2cJ97W',
////                    'commodities' => [
////                        [
////                            'count' => 1,
////                            'id' => '479198922724741120'
////                        ]
////                    ],
////                    'boxes' => [],
////                    'formData' => [
////                        'consigneeAddress' => [
////                        ],
////                    ]
////                ]
////            ]
////        ]);
////        // 断言会抛出异常
////        $response->assertStatus(422);
////        $response->assertSee("\u7981\u6b62\u521b\u5efa\u591a\u4e2a\u53d1\u8d27\u5355");
//    }

    /**
     * 订单更新，不能创建新的发货单
     */
//    public function testUpdateCouldNotAddNewDelivery()
//    {
//        $this->hostUserLoginBefore();
//
//        // 先填充一个 大宗订单，
//        $order = factory(BulkOutboundOrder::class)->create([
//            'user_id' => 80000,
//        ]);
//
//        $response = $this->patchJson('/home/outbound-orders/' . $order->id, [
//            'orderType' => 'transfer',
//            'isTransport' => false,
//            'deliveries' => [
//                [
//                    '_id' => 'nWoZmc',
//                    'commodities' => [
//                        [
//                            'count' => 1,
//                            'id' => '479198922531803136'
//                        ]
//                    ],
//                    'boxes' => [],
//                    'formData' => [
//                        'consigneeAddress' => [
//                        ],
//                        'sub_box_type' => false,
//                        'warehouse_code' => 'DPX1'
//                    ]
//                ],
//            ]
//        ]);
//        // 断言会抛出异常
//        $response->assertStatus(422);
//        $response->assertSee("\u7981\u6b62\u65b0\u589e\u53d1\u8d27\u5355");
//    }


    /**
     * @return void
     * 确认上传箱唛时，如果渠道不同，应该报错
     */
//    public function testDeliveriesChannelMustBeSame()
//    {
//        $this->hostUserLoginBefore();
//
//        // 先填充一个 大宗订单，
//        $order = factory(BulkOutboundOrder::class)->create([
//            'user_id' => 80000,
//            'shipping_channel_key' => 'UPS_GRD',
//        ]);
//        $d1 = factory(OutboundOrderDelivery::class)->create([
//            'order_id' => $order,
//        ]);
//        $d2 = factory(OutboundOrderDelivery::class)->create([
//            'order_id' => $order,
//            'shipping_channel_key' => 'FedEx_GRD',
//        ]);
//
//        $address = [
//            'name' => 'test',
//            'phone' => '123456789',
//            'country' => 'US',
//            'state' => 'CA',
//            'city' => 'Los Angeles',
//            'street1' => '1234',
//            'postal_code' => '123456',
//            'company_name' => 'abc'
//        ];
//        $d1->shipTo()->create($address);
//        $d2->shipTo()->create($address);
//
//        $response = $this->patch("/home/outbound-orders/{$order->id}/change-state", [
//            'event' => 'confirm-packing-slip'
//        ]);
//        $response->assertSee("所有发货单需要统一渠道");
//    }
}

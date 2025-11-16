<?php

namespace OutboundOrderDeliveriesController;

use App\Commodity;
use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class BatchStoreTest extends UnitTestCase
{
    public function testBatchStoreBase()
    {
        $url = 'admin.outbound-order-delivery-boxes.batch-store';

        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
            'user_id' => 80000
        ]);

        $commodity1 = factory(Commodity::class)->create([
           'user_id' => 80000,
        ]);

        $requestData = [
            'order_id' => $order->id,
            'boxes' => [
                [
                    'box_count' => 3,
                    'weight' => 30,
                    'packing_material_id' => null,
                    'type' => 'box',
                    'items' => [
                        [
                            'count' => 10,
                            'commodity_id' => $commodity1->id,
                        ]
                    ],
                ]
            ],
        ];

        $response = $this->adminSignIn()->postJson(route($url), $requestData);
        $response->assertOk();

        $order->refresh();
        // 查看下箱子数量是否正确
        $boxes = $order->boxes;
        $this->assertCount(3, $boxes);
        // 查看箱子内数据写入情况
        foreach ($boxes as $box) {
            $this->assertEquals(30, $box->getRawOriginal('weight'));
            $this->assertEquals(null, $box-> packing_material_id);
            $this->assertEquals('box', $box->type);
            // 查看下商品情况
            $items = $box->items;
            $this->assertCount(1, $items);
            foreach ($items as $item) {
                $this->assertEquals(10, $item->count);
                $this->assertEquals($commodity1->id, $item->commodity_id);
            }
        }

        $commodity2 = factory(Commodity::class)->create();
        // 在原本基础上 在进行一下修改覆盖添加
        $requestData = [
            'order_id' => $order->id,
            'boxes' => [
                [
                    'box_count' => 3,
                    'weight' => 30,
                    'packing_material_id' => null,
                    'type' => 'box',
                    'items' => [
                        [
                            'count' => 10,
                            'commodity_id' => $commodity1->id,
                        ]
                    ],
                ],
                [
                    'box_count' => 5,
                    'weight' => 60,
                    'packing_material_id' => null,
                    'type' => 'box',
                    'items' => [
                        [
                            'count' => 5,
                            'commodity_id' => $commodity1->id,
                        ],
                        [
                            'count' => 6,
                            'commodity_id' => $commodity2->id,
                        ]
                    ],
                ],
            ],
        ];
        $response = $this->adminSignIn()->postJson(route($url), $requestData);
        $response->assertOk();

        $order->refresh();
        // 查看下箱子数量是否正确
        $boxes = $order->boxes;
        $this->assertCount(8, $boxes);
        // 查看箱子内数据写入情况
        foreach ($boxes as $box) {
            $weight = $box->getRawOriginal('weight');
            if ($weight == 60) {
                $this->assertEquals(60, $weight);
                $this->assertEquals(null, $box-> packing_material_id);
                $this->assertEquals('box', $box->type);
                // 查看下商品情况
                $items = $box->items;
                $this->assertCount(2, $items);
                foreach ($items as $item) {
                    if ($item->commodity_id == $commodity1->id) {
                        $this->assertEquals(5, $item->count);
                    } else {
                        $this->assertEquals(6, $item->count);
                    }
                }
            } else {
                $this->assertEquals(30, $weight);
                $this->assertEquals(null, $box-> packing_material_id);
                $this->assertEquals('box', $box->type);
                // 查看下商品情况
                $items = $box->items;
                $this->assertCount(1, $items);
                foreach ($items as $item) {
                    $this->assertEquals(10, $item->count);
                    $this->assertEquals($commodity1->id, $item->commodity_id);
                }
            }
        }

        // 看一眼最新的数据返回
        $url = 'admin.outbound-order-delivery-boxes.get-store-box-data';
        $response = $this->adminSignIn()->get(route($url, ['order_id' => $order->id]));
        $response->assertOk();
        foreach ($response->json()['data'] as $box) {
            if ($box['box_count'] == 3) {
                $this->assertEquals(null, $box['packing_material_id']);
                $this->assertEquals('box', $box['type']);
                $this->assertCount(1, $box['items']);
                foreach ($box['items'] as $item) {
                    $this->assertEquals(10, $item['count']);
                    $this->assertEquals($commodity1->id, $item['commodity_id']);
                }
                $this->assertEquals('1-3', $box['box_number']);
            } else {
                $this->assertEquals(null, $box['packing_material_id']);
                $this->assertEquals('box', $box['type']);
                $this->assertCount(2, $box['items']);
                foreach ($box['items'] as $item) {
                    if ($item['commodity_id'] == $commodity1->id) {
                        $this->assertEquals(5, $item['count']);
                    } else {
                        $this->assertEquals(6, $item['count']);
                    }
                }
                $this->assertEquals('4-8', $box['box_number']);
            }
        }
    }
}
// @codingStandardsIgnoreEnd

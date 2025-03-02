<?php

namespace OutboundOrderDeliveryBoxesControllerTest;

use App\BulkOutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\User;
use Tests\Unit\UnitTestCase;

class BatchLabelsTest extends UnitTestCase
{
    public function testBatchLabelsRequest()
    {
        $url = 'home.outbound-order-delivery-boxes.batch-labels';
        $user = User::query()->find(80000);
        $this->signIn($user);

        // 创建订单数据
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => $user->id,
            'order_type' => BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        // 首先测试在草稿状态下是可以上传的
        $order->state = BulkOutboundOrder::STATE_DRAFT;
        $order->save();

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
            'tracking_no' => '1234567890',
            'label_image_url' => 'label-of-1234567890',
        ]);
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ]
        ]);
        $response->assertOk();
        $this->assertCount(0, $response->json()['data']['fails']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_UNCHARGED;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_CHARGING;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);

        // 修改订单状态， 除去草稿状态都试一下上传
        $order->state = BulkOutboundOrder::STATE_FINISHED;
        $order->save();
        $response = $this->patchJson(route($url), [
            'labels' => [
                [
                    'tracking' => '1234567890',
                    'label_image_url' => 'label-of-1234567890',
                ],
            ],
        ]);
        $this->assertEquals("订单当前状态已无法上传Label，请确保订单状态为草稿", $response->json()['data']['fails'][0]['error']);
    }
}

<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\OutboundOrder;
use Tests\FeatureTestCase;

class OutboundOrderDeliveriesControllerTest extends FeatureTestCase
{
    /**
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->signIn($this->user);
    }

    /**
     * 验证保存地址时国家长度校验
     * @return void
     */
    public function testAddressSaveWhenCountryLengthInvalid(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $body = [
            'country' => 'USA',
        ];

        $response = $this->json(
            'POST',
            route('home.outbound-order-delivery.address-save', $order->id),
            $body
        );

        $response->assertStatus(400);
        $response->assertJson([
            'message' => __('validation.size.string', [
                'attribute' => 'country',
                'size' => 2,
            ]),
        ]);
    }
}

<?php

namespace Feature\Http\Controllers\Home;

use App\OutboundOrder;
use App\OutboundOrderBox;
use App\User;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/OutboundOrderDeliveryBoxesController.php
 */
class OutboundOrderDeliveryBoxesControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
        ]);
        $outboundOrderDeliveryBox = factory(OutboundOrderBox::class)->create([
            'order_id' => $outboundOrder->id,
        ]);

        $response = $this->json('PATCH', route('home.outbound-order-delivery-boxes.update', $outboundOrderDeliveryBox->id), [
            'tracking_number' => '1ZR726A70305652950',
            'label' => 'label-of-pdfs/ignore-label-test.png',
        ]);
        $response->assertStatus(200);

        $response = $this->json('PATCH', route('home.outbound-order-delivery-boxes.update', $outboundOrderDeliveryBox->id), [
            'tracking_number' => '1ZR726A70305652950',
            'label' => 'label-of-pdfs/ignore-label-test.png',
        ]);
        $response->assertStatus(200);

        $outboundOrderDeliveryBox->refresh();
        $this->assertEquals('1ZR726A70305652950', $outboundOrderDeliveryBox->tracking_no);
        $this->assertEquals('label-of-pdfs/ignore-label-test.png', $outboundOrderDeliveryBox->getRawOriginal('label_image_url'));
    }
}
// @codingStandardsIgnoreEnd

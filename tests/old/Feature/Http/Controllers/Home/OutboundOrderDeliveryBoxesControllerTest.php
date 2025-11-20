<?php

namespace Feature\Http\Controllers\Home;

use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/OutboundOrderDeliveryBoxesController.php
 */
class OutboundOrderDeliveryBoxesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testUpdate()
    {
        $this->hostUserLoginBefore();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'state' => OutboundOrder::STATE_FINISHED,
        ]);
        $bulkOutboundOrderDeliveryBox = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_number' => '1ZR726A70305652950',
                    'label' => null,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/outbound-order-delivery-boxes/483686476199104512
             * method = PATCH
             * body = [{"tracking_number":"1ZR726A70305652950","label":null}]
             */
            $response = $this->json('PATCH', 'home/outbound-order-delivery-boxes/' . $bulkOutboundOrderDeliveryBox->id, $body);
            $response->assertStatus(200);
        }
    }
}
// @codingStandardsIgnoreEnd

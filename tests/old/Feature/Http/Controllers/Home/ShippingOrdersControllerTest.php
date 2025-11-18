<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\ReturnOrder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/ShippingOrdersController.php
 */
// @codingStandardsIgnoreStart
class ShippingOrdersControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testUpdateOrderManually()
    {
        $this->hostUserLoginBefore();
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'tracking_number' => '396273763992',
                    'label' => null,
                    'orderType' => 'return-order',
                    'updateType' => 'tracking',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/shipping-orders/483528302754140160
             * method = PATCH
             * body = [{"tracking_number":"396273763992","label":null,"orderType":"return-order","updateType":"tracking"}]
             */
            $response = $this->json('PATCH', 'home/shipping-orders/' . $returnOrder->id, $body);
            $response->assertStatus(200);
        }
    }
}
// @codingStandardsIgnoreEnd

<?php

namespace Tests\Feature\Http\Controllers\Home;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/ShippingChargeCalculateController.php
 */
class ShippingChargeCalculateControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testIndex()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/shipping-charge-calculator
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/shipping-charge-calculator', $body);
            $response->assertStatus(200);
        }
    }
}

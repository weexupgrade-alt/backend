<?php

namespace Tests\Feature\Http\Controllers\Home;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/WarehouseAddressController.php
 */
class WarehouseAddressControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testSetDefaultAddress()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-address/set-default/3
             * method = PATCH
             * body = [[]]
             */
            $response = $this->json('PATCH', 'home/warehouse-address/set-default/1', $body);
            $response->assertStatus(200);
        }
    }
}

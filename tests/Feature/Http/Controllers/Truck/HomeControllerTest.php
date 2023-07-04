<?php

namespace Tests\Feature\Http\Controllers\Truck;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Truck/HomeController.php
 */
class HomeControllerTest extends FeatureTestCase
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
             * url = /truck-service
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'truck-service', $body);
            $response->assertStatus(200);
        }
    }
}

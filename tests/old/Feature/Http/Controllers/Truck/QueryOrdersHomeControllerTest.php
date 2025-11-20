<?php

namespace Tests\Feature\Http\Controllers\Truck;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Truck/QueryOrdersHomeController.php
 */
class QueryOrdersHomeControllerTest extends FeatureTestCase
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
                array(
                    'g' => '1681564003683',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/truck-service/queries
             * method = GET
             * body = [{"g":"1681564003683","perPage":"50","page":"1"}]
             */
            $response = $this->json('GET', 'truck-service/queries', $body);
            $response->assertStatus(200);
        }
    }
}

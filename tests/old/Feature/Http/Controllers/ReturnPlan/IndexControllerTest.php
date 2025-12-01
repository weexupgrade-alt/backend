<?php

namespace Tests\Feature\Http\Controllers\ReturnPlan;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/ReturnPlan/IndexController.php
 */
class IndexControllerTest extends FeatureTestCase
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
             * url = /return-plan
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'return-plan', $body);
            $response->assertStatus(200);
        }
    }
}

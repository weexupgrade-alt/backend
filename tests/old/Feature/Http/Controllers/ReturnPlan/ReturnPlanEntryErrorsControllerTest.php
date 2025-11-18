<?php

namespace Tests\Feature\Http\Controllers\ReturnPlan;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/ReturnPlan/ReturnPlanEntryErrorsController.php
 */
class ReturnPlanEntryErrorsControllerTest extends FeatureTestCase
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
                    'state' => 'waiting_for_process',
                    'g' => '1680575334105',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'state' => 'finished',
                    'g' => '1680762709139',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /return-plan/errors
             * method = GET
             * body = [{"state":"waiting_for_process","g":"1680575334105","perPage":"50","page":"1"},{"state":"finished","g":"1680762709139","perPage":"50","page":"1"}]
             */
            $response = $this->json('GET', 'return-plan/errors', $body);
            $response->assertStatus(200);
        }
    }
}

<?php

namespace Tests\Feature\Http\Controllers\ReturnPlan;

use App\BulkCommodity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/ReturnPlan/CommoditiesController.php
 */
class CommoditiesControllerTest extends FeatureTestCase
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
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '2',
                    'barCode' => '921011256424',
                ),
            2 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => 'RP822972304010003',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /return-plan/commodities
             * method = GET
             * body = [{"perPage":"50","page":"1"},{"perPage":"50","page":"1","warehouseId":"2","barCode":"921011256424"},{"perPage":"50","page":"1","barCode":"RP822972304010003"}]
             */
            $response = $this->json('GET', 'return-plan/commodities', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->hostUserLoginBefore();
        $commodity = factory(BulkCommodity::class)->create(['user_id' => 80000]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /return-plan/commodities/428128374553186304
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'return-plan/commodities/' . $commodity->id, $body);
            $response->assertStatus(200);
        }
    }
}

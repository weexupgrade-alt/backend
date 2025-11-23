<?php

namespace Tests\Feature\Http\Controllers\Home;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/SettingsController.php
 */
class SettingsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testStore()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'balance_lower_than' => '80',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/settings
             * method = POST
             * body = [{"balance_lower_than":"80"}]
             */
            $response = $this->json('POST', 'home/settings', $body);
            $response->assertStatus(200);
        }
    }
}

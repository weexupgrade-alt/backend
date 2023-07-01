<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ShippingChannelsController.php
 */
class ShippingChannelsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testAll()
    {
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'g' => '1681226959398',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/shipping-channels
             * method = GET
             * body = [[],{"g":"1681226959398","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/shipping-channels', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testEdit()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/shipping-channels/ZIPTO_EXP_PLUS/edit
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/shipping-channels/ZIPTO_EXP_PLUS/edit', $body);
            $response->assertStatus(200);
        }
    }
}

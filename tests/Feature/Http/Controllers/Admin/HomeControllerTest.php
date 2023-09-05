<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/HomeController.php
 */
class HomeControllerTest extends FeatureTestCase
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
    public function testSubmitDhlManifest()
    {
        $bodyList = array(
            0 =>
                array(
                    'orderIds' => 'user_id:82793:active',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/submit-dhl-manifest
             * method = POST
             * body = [{"orderIds":"user_id:82793:active"}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/submit-dhl-manifest', $body);
            $response->assertStatus(200);
        }
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin', $body);
            $response->assertStatus(200);
        }
    }

    public function testRevisionable()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680582233555',
                    'perPage' => '50',
                    'page' => '1',
                    'queryModelId' => '483481596582825984',
                ),
            1 =>
                array(
                    'g' => '1682267583569',
                    'perPage' => '50',
                    'page' => '1',
                    'queryModelId' => '41',
                    'y' => '2022',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/revisionable
             * method = GET
             * body = [{"g":"1680582233555","perPage":"50","page":"1","queryModelId":"483481596582825984"},{"g":"1682267583569","perPage":"50","page":"1","queryModelId":"41","y":"2022"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/revisionable', $body);
            $response->assertStatus(200);
        }
    }
}

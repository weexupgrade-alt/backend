<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ManifestsController.php
 */
class ManifestsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680639300375',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/manifests
             * method = GET
             * body = [{"g":"1680639300375","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/manifests', $body);
            $response->assertStatus(200);
        }
    }

    public function testStore()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/manifests
             * method = POST
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/manifests', $body);
            $response->assertStatus(200);
        }
    }
}

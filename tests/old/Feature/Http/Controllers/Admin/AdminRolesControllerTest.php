<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/AdminRolesController.php
 */
class AdminRolesControllerTest extends FeatureTestCase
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
                array(),
            1 =>
                array(
                    'g' => '1681358013702',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-roles
             * method = GET
             * body = [[],{"g":"1681358013702","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-roles', $body);
            $response->assertStatus(200);
        }
    }

    public function testShow()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/admin-roles/1
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/admin-roles/1', $body);
            $response->assertStatus(200);
        }
    }

    public function testUpdate()
    {
        $bodyList = array(
            0 =>
                array(
                    'name' => 'CS_MANAGER',
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('PATCH', 'admin/admin-roles/1', $body);
            $response->assertStatus(200);
        }
    }
}

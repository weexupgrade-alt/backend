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
        $response = $this->adminSignIn()->json('GET', 'admin/admin-roles');
        $response->assertStatus(200);
    }

    public function testShow()
    {
        $response = $this->adminSignIn()->json('GET', 'admin/admin-roles/1');
        $response->assertStatus(200);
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

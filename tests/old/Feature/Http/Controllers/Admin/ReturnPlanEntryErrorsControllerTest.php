<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnPlanEntryErrorsController.php
 */
class ReturnPlanEntryErrorsControllerTest extends FeatureTestCase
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
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1682689297694',
                    'perPage' => '15',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entry-errors
             * method = GET
             * body = [{"g":"1682689297694","perPage":"15","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entry-errors', $body);
            $response->assertStatus(200);
        }
    }
}

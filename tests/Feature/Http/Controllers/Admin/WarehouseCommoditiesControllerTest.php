<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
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
                    'perPage' => '50',
                    'page' => '1',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => '8005002192',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
            2 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => '8159500006',
                    'warehouseId' => '2',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
            3 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => 80000,
                    'barCode' => '8281500045',
                    'queryBarcode' => '8281500045',
                    'search' =>
                        array(
                            'containerId' => 1,
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-commodities
             * method = GET
             * body = [{"perPage":"50","page":"1","search":{"containerId":null}},{"perPage":"50","page":"1","barCode":"8005002192","search":{"containerId":null}},{"perPage":"50","page":"1","barCode":"8159500006","warehouseId":"2","search":{"containerId":null}},{"perPage":"50","page":"1","userId":null,"barCode":"8281500045","queryBarcode":"8281500045","search":{"containerId":null}}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-commodities', $body);
            $response->assertStatus(200);
        }
    }
}

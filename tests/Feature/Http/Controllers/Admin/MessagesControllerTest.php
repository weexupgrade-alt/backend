<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/MessagesController.php
 */
class MessagesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680809374514',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680809374514',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                ),
            2 =>
                array(
                    'g' => '1680809374514',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'filter_userid' => '81224',
                ),
            3 =>
                array(
                    'g' => '1681507918249',
                    'perPage' => '50',
                    'page' => '1',
                    'namespace' => 'bulk_to_common',
                    'multiSkuOrBarCode' => null,
                    'filter_userid' => '81567',
                ),
            3 =>
                array(
                    'g' => '1681507918249',
                    'perPage' => '50',
                    'page' => '1',
                    'namespace' => 'bulk_to_common',
                    'multiSkuOrBarCode' => 'sku1',
                    'filter_userid' => '81567',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/messages
             * method = GET
             * body = [{"g":"1680809374514","perPage":"50","page":"1"},{"g":"1680809374514","perPage":"50","page":"1","warehouseId":"11"},{"g":"1680809374514","perPage":"50","page":"1","warehouseId":"11","filter_userid":"81224"},{"g":"1681507918249","perPage":"50","page":"1","namespace":"bulk_to_common","filter_barcode":null,"filter_userid":"81567"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/messages', $body);
            $response->assertStatus(200);
        }
    }
}

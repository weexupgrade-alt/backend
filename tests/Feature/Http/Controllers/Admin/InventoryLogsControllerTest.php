<?php

namespace Tests\Feature\Http\Controllers\Admin;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/InventoryLogsController.php
 */
class InventoryLogsControllerTest extends FeatureTestCase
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
                    'g' => '1680315793675',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680315793675',
                    'perPage' => '50',
                    'page' => '1',
                    'queryBarcode' => 'SS58',
                ),
            2 =>
                array(
                    'g' => '1680315793675',
                    'perPage' => '50',
                    'page' => '1',
                    'queryBarcode' => null,
                    'querySKU' => 'SS58',
                ),
            3 =>
                array(
                    'g' => '1680484658923',
                    'perPage' => '50',
                    'page' => '1',
                    'queryBarcode' => null,
                    'warehouseId' => '1',
                    'querySKU' => 'AAP73252202',
                ),
            4 =>
                array(
                    'g' => '1680771319280',
                    'perPage' => '50',
                    'page' => '1',
                    'queryBarcode' => null,
                    'queryUserId' => '81948',
                    'warehouseId' => '2',
                    'querySKU' => 'HPNCD2-CHI',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/inventory-logs
             * method = GET
             * body = [{"g":"1680315793675","perPage":"50","page":"1"},{"g":"1680315793675","perPage":"50","page":"1","queryBarcode":"SS58"},{"g":"1680315793675","perPage":"50","page":"1","queryBarcode":null,"querySKU":"SS58"},{"g":"1680484658923","perPage":"50","page":"1","queryBarcode":null,"warehouseId":"1","querySKU":"AAP73252202"},{"g":"1680771319280","perPage":"50","page":"1","queryBarcode":null,"queryUserId":"81948","warehouseId":"2","querySKU":"HPNCD2-CHI"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/inventory-logs', $body);
            $response->assertStatus(200);
        }
    }
}

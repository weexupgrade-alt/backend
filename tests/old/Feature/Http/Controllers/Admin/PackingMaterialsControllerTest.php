<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\PackingMaterial;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/PackingMaterialsController.php
 */
class PackingMaterialsControllerTest extends FeatureTestCase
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
                array(),
            1 =>
                array(
                    'g' => '1681267879925',
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/packing-materials
             * method = GET
             * body = [[],{"g":"1681267879925","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/packing-materials', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testEdit()
    {
        $packingMaterial = factory(PackingMaterial::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/packing-materials/3/edit
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/packing-materials/' . $packingMaterial->id . '/edit', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $packingMaterial = factory(PackingMaterial::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'chinese_name' => 'L包装箱241812',  // @codingStandardsIgnoreLine
                    'english_name' => 'L box 241812',
                    'barcode' => 'BOX_LG',
                    'charge' => '3.50',
                    'length' => '58.00',
                    'width' => '43.00',
                    'height' => '30.00',
                    'weight' => '1200.00',
                    'id' => $packingMaterial->id,
                    'created_at' => '2017-06-02T00:04:04.000000Z',
                    'updated_at' => '2023-01-20T05:16:39.000000Z',
                    'full_barcode' => '[PKG]BOX_LG',
                    'currency' => 'USD'
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/packing-materials/3
             * method = PATCH
             * body = [{"name":"L\u5305\u88c5\u7bb1241812","barcode":"BOX_LG","charge":"3.50","length":"58.00","width":"43.00","height":"30.00","weight":"1200.00","id":3,"created_at":"2017-06-02T00:04:04.000000Z","updated_at":"2023-01-20T05:16:39.000000Z","full_barcode":"[PKG]BOX_LG"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/packing-materials/' . $packingMaterial->id, $body);
            $response->assertStatus(200);
        }
    }
}

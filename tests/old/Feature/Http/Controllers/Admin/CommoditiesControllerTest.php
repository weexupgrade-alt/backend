<?php

namespace Tests\old\Feature\Http\Controllers\Admin;

use App\Commodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/CommoditiesController.php
 */
class CommoditiesControllerTest extends FeatureTestCase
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
                    'g' => '1680484717824',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680484717824',
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => 'AAP73252202',
                ),
            2 =>
                array(
                    'g' => '1680658938444',
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => 'HR-T05',
                    'warehouseId' => '2',
                ),
            3 =>
                array(
                    'g' => '1681352284410',
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => 'MXJ-3LAYERWHEEL',
                    'warehouseId' => '1',
                    'userId' => '82297',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/commodities
             * method = GET
             * body = [{"g":"1680484717824","perPage":"50","page":"1"},{"g":"1680484717824","perPage":"50","page":"1","barCode":"AAP73252202"},{"g":"1680658938444","perPage":"50","page":"1","barCode":"HR-T05","warehouseId":"2"},{"g":"1681352284410","perPage":"50","page":"1","barCode":"MXJ-3LAYERWHEEL","warehouseId":"1","userId":"82297"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/commodities', $body);
            $response->assertStatus(200);
        }
    }

    public function testShow()
    {
        $commodity = factory(Commodity::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/commodities/418740825355325440
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/commodities/' . $commodity->id, $body);
            $response->assertStatus(200);
        }
    }

    public function testUpdate()
    {
        $url = 'https://cdn-assets.iannil.net//commodities/2023/03/93743168-778e-4a40-b681-e51b1c1a17a5';
        $bodyList = array(
            0 =>
                array(
                    'user_id' => 80000,
                    'barCode' => '8278500008',
                    'SKU' => '100INK-Powder',
                    'category_id' => 11,
                    'declareChineseName' => '100ml墨水+1KG粉',
                    'declareEnglishName' => '100ml INK-Powder',
                    'description' => 'INK  Hot Melt Powder',
                    'declareValue' => '10.00',
                    'weight' => '1900',
                    'length' => '26.50',
                    'width' => '15.50',
                    'height' => '12.50',
                    'platformSKU' => '100INK-Powder',
                    'hsCode' => '3506919090',
                    'provenance' => '中国',
                    'imageUrl' => $url,
                    'hasBattery' => false,
                    'state' => 'enabled',
                    'url' => null,
                    'lower_than' => 30,
                    'id' => factory(Commodity::class)->create()->id,
                    'image' => 'commodities/2023/03/93743168-778e-4a40-b681-e51b1c1a17a5',
                    'sorting_count' => 0,
                    'created_at' => '2023-03-13T05:50:48.000000Z',
                    'updated_at' => '2023-03-13T09:37:54.000000Z',
                    'deleted_at' => null,
                    'shopify_id' => null,
                ),
            1 =>
                array(
                    'user_id' => 80000,
                    'barCode' => '8147600286',
                    'SKU' => '1708219-mat-lg',
                    'category_id' => 2,
                    'declareChineseName' => '垫子-浅绿',
                    'declareEnglishName' => 'mat-light green',
                    'description' => null,
                    'declareValue' => '2.00',
                    'weight' => '470.00',
                    'length' => '39.00',
                    'width' => '22.00',
                    'height' => '6.00',
                    'platformSKU' => null,
                    'hsCode' => null,
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => false,
                    'state' => 'disabled',
                    'url' => null,
                    'lower_than' => null,
                    'id' => factory(Commodity::class)->create()->id,
                    'image' => null,
                    'sorting_count' => 0,
                    'created_at' => '2020-12-08T03:25:10.000000Z',
                    'updated_at' => '2023-03-11T13:16:49.000000Z',
                    'deleted_at' => null,
                    'shopify_id' => null,
                ),
            2 =>
                array(
                    'user_id' => 80000,
                    'barCode' => '8167201957',
                    'SKU' => 'DAB-7',
                    'category_id' => 28,
                    'declareChineseName' => '电子杆',
                    'declareEnglishName' => 'DAB-7',
                    'description' => null,
                    'declareValue' => '10.00',
                    'weight' => '3103.00',
                    'length' => '31',
                    'width' => '30',
                    'height' => '22',
                    'platformSKU' => null,
                    'hsCode' => null,
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => false,
                    'state' => 'enabled',
                    'url' => null,
                    'lower_than' => null,
                    'id' => factory(Commodity::class)->create()->id,
                    'image' => null,
                    'sorting_count' => 0,
                    'created_at' => '2022-12-02T08:53:08.000000Z',
                    'updated_at' => '2023-03-13T03:03:29.000000Z',
                    'deleted_at' => null,
                    'shopify_id' => null,
                    'redirect' => 'admin.commodities.index',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/commodities/475901504490967040
             * method = PATCH
             * body = [{"user_id":82785,"barCode":"8278500008","SKU":"100INK-Powder","category_id":11,"declareChineseName":"100ml\u58a8\u6c34+1KG\u7c89","declareEnglishName":"100ml INK-Powder","description":"INK  Hot Melt Powder","declareValue":"10.00","weight":"1900","length":"26.50","width":"15.50","height":"12.50","platformSKU":"100INK-Powder","hsCode":"3506919090","provenance":"\u4e2d\u56fd","imageUrl":"https:\/\/cdn-assets.iannil.net\/\/commodities\/2023\/03\/93743168-778e-4a40-b681-e51b1c1a17a5","hasBattery":false,"state":"enabled","url":null,"lower_than":30,"id":"475901504490967040","image":"commodities\/2023\/03\/93743168-778e-4a40-b681-e51b1c1a17a5","sorting_count":0,"created_at":"2023-03-13T05:50:48.000000Z","updated_at":"2023-03-13T09:37:54.000000Z","deleted_at":null,"shopify_id":null},{"user_id":81476,"barCode":"8147600286","SKU":"1708219-mat-lg","category_id":2,"declareChineseName":"\u57ab\u5b50-\u6d45\u7eff","declareEnglishName":"mat-light green","description":null,"declareValue":"2.00","weight":"470.00","length":"39.00","width":"22.00","height":"6.00","platformSKU":null,"hsCode":null,"provenance":null,"imageUrl":null,"hasBattery":false,"state":"disabled","url":null,"lower_than":null,"id":120768,"image":null,"sorting_count":0,"created_at":"2020-12-08T03:25:10.000000Z","updated_at":"2023-03-11T13:16:49.000000Z","deleted_at":null,"shopify_id":null},{"user_id":81672,"barCode":"8167201957","SKU":"DAB-7","category_id":28,"declareChineseName":"\u7535\u5b50\u6746","declareEnglishName":"DAB-7","description":null,"declareValue":"10.00","weight":"3103.00","length":"31","width":"30","height":"22","platformSKU":null,"hsCode":null,"provenance":null,"imageUrl":null,"hasBattery":false,"state":"enabled","url":null,"lower_than":null,"id":"439346217273659392","image":null,"sorting_count":0,"created_at":"2022-12-02T08:53:08.000000Z","updated_at":"2023-03-13T03:03:29.000000Z","deleted_at":null,"shopify_id":null,"redirect":"admin.commodities.index"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/commodities/' . $body['id'], $body);
            $response->assertStatus(200);
        }
    }
}

<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/CommoditiesController.php
 */
class CommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     * public function testBatchStore()
     * {
     * $bodyList = array(
     * 0 =>
     * array(
     * 'language' => 'zh_CN',
     * 'file' =>
     * array(),
     * ),
     * );
     * foreach ($bodyList as $body) {
     * $response = $this->json('POST', 'home/commodities/batch-create', $body);
     * $response->assertStatus(200);
     * }
     * }
     * @todo 文件上传，现还无法正常单元测试
     */

    /**
     * @return void
     */
    public function testChangeType()
    {
        $commodities = factory(Commodity::class)->create([
            'user_id' => 80000,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000
            ])->id,
        ]);
        $warehousesStorage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodities->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'warehouse_id' => 1,
            'container_id' => $warehousesStorage->container_id,
            'commodity_id' => $commodities->id,
            'mounted_count' => 10,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box->id
        ]);
        $getStorageReturn = [[
            'type' => 'box',
            'warehouse_id' => 1,
            'container_id' => $bulkWarehouseStorage->container_id
        ]];
        $bodyList = array(
            0 =>
                array(
                    'count' => '1',
                    'newBarCode' => $commodities->barCode,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/commodities/15830/change-type
             * method = PATCH
             * body = [{"count":"1","newBarCode":"8119700012"}]
             */
            $response = $this->json('PATCH', 'home/commodities/' . $commodities->id . '/change-type', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testPrint()
    {
        $commodities = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commoditiesCustom = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ids' =>
                        array(
                            0 => $commodities->id,
                        ),
                    'nums' => '10',
                    'language' => 'zh_CN',
                ),
            1 =>
                array(
                    'printStyle' => 'custom',
                    'ids' =>
                        array(
                            0 => $commoditiesCustom->id,
                        ),
                    'nums' => '1',
                    'style' => 'custom',
                    'page-width' => '1000',
                    'page-height' => '1000',
                    'barcode-width' => '250',
                    'barcode-height' => '250',
                    'font-size' => '5',
                    'font-height' => '5',
                    'barcode-margin-bottom' => null,
                    'submitted' => 'true',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/commodities/print
             * method = GET
             * body = [{"ids":["121295"],"nums":"10","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzExOTUzLCJleHAiOjE2ODAzOTgzNTMsIm5iZiI6MTY4MDMxMTk1MywianRpIjoibFBpRmVCdld2VWRuMnkwTCIsInN1YiI6IjgxMDI4IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.DgqNhWMkMeDbTc7wCV04tqVyK3iL10nuhtispyFVBWg","language":"zh_CN"},{"printStyle":"custom","ids":["367491692334551040"],"nums":"1","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzE2ODE1LCJleHAiOjE2ODA0MDMyMTUsIm5iZiI6MTY4MDMxNjgxNSwianRpIjoiNEI4eWpZWXBjUTNWQmtkciIsInN1YiI6IjgyMDIyIiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.oAUdYv6QXAwO1OlUtWD4uPv-rZzkV8HRC0RGg5x3FH4","style":"custom","page-width":"1000","page-height":"1000","barcode-width":"250","barcode-height":"250","font-size":"5","font-height":"5","barcode-margin-bottom":null,"submitted":"true"}]
             */
            $response = $this->json('GET', 'home/commodities/print', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @group ExcelExport
     */
    public function testIndex()
    {
        factory(Commodity::class)->create([
            'user_id' =>  80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/commodities
             * method = HEAD
             * body = [{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgxMTExMDM4LCJleHAiOjE2ODExOTc0MzgsIm5iZiI6MTY4MTExMTAzOCwianRpIjoiZklscVh0UnR2VklXVHBNaiIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-fjHFGWjAl0LkI5uWG7zNjMwz-u6J0ARaLQQ5ZrrPs4","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/commodities', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);
        }
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => true,
                    'SKU' => 'YF-E0199C-Box',
                    'category_id' => 28,
                    'declareChineseName' => '迷你按摩器',
                    'declareEnglishName' => 'massager',
                    'declareValue' => '10',
                    'weight' => '450',
                    'length' => '20',
                    'width' => '15',
                    'height' => '10',
                    'imageUrl' => 'commodities/2023/03/d985b8e0-eb57-400c-9518-2be44d26805e',
                    'image' => 'commodities/2023/03/d985b8e0-eb57-400c-9518-2be44d26805e',
                ),
            1 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => false,
                    'SKU' => 'T20Y-2',
                    'category_id' => 7,
                    'declareChineseName' => 'T20Y遥控器',
                    'declareEnglishName' => 'Smart toilet remote control',
                    'declareValue' => '20',
                    'weight' => '190',
                    'length' => '22',
                    'width' => '15',
                    'height' => '6',
                    'image' => null,
                ),
            2 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => true,
                    'SKU' => 'Purple-3200',
                    'category_id' => 19,
                    'declareChineseName' => '锂电池',
                    'declareEnglishName' => 'Li-ion battery',
                    'description' => 'rechargeable battery',
                    'declareValue' => '2',
                    'weight' => '92',
                    'length' => '7.5',
                    'width' => '4',
                    'height' => '2.5',
                    'provenance' => '中国',
                    'imageUrl' => 'commodities/2023/04/c61bac27-c1b1-478c-8c25-034a1410df3b',
                    'image' => 'commodities/2023/04/c61bac27-c1b1-478c-8c25-034a1410df3b',
                ),
            3 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => true,
                    'SKU' => 'ZCJRQ12V5KW51JT01V0',
                    'category_id' => 28,
                    'declareChineseName' => '驻车加热器',
                    'declareEnglishName' => 'Air heater parking heater',
                    'description' => '() VEVORbrand 5KW Diesel Air Heater 10L Tank Diesel Heater 12V Diesel Parking Heater Muffler with LCD Thermostat and Remote Control for RV Bus Trailer Mo',
                    'length' => '47',
                    'width' => '44',
                    'height' => '26',
                    'weight' => '7450',
                    'declareValue' => '98.99',
                    'platformSKU' => 'ZCJRQ12V5KW51JT01V0',
                    'image' => null,
                ),
            4 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => true,
                    'SKU' => 'CP2500-AM',
                    'category_id' => 9,
                    'declareChineseName' => '便携式储能电源',
                    'declareEnglishName' => 'PORTABLE POWER STATION',
                    'description' => 'CP2500-AM',
                    'declareValue' => '1085.71',
                    'weight' => '31',
                    'length' => '57',
                    'width' => '47.5',
                    'height' => '52.5',
                    'platformSKU' => 'CP2500-AM',
                    'hsCode' => '8507600090',
                    'provenance' => 'CHINA',
                    'imageUrl' => 'commodities/2023/04/0f4728de-11aa-4673-b285-386843fe53dd',
                    'image' => 'commodities/2023/04/0f4728de-11aa-4673-b285-386843fe53dd',
                ),
            5 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => false,
                    'SKU' => 'H1480',
                    'category_id' => 18,
                    'declareChineseName' => '汽车工具套装',
                    'declareValue' => '5',
                    'weight' => '1070',
                    'length' => '47',
                    'width' => '24',
                    'height' => '4',
                    'platformSKU' => 'H148',
                    'provenance' => 'CN',
                    'imageUrl' => 'commodities/2023/04/612ebca7-5d1b-46a2-89a5-96faa97c5a41',
                    'hsCode' => '4202990000',
                    'declareEnglishName' => 'Car Tool Set',
                    'image' => 'commodities/2023/04/612ebca7-5d1b-46a2-89a5-96faa97c5a41',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/commodities
             * method = POST
             * body = [{"state":"enabled","hasBattery":true,"SKU":"YF-E0199C-Box","category_id":28,"declareChineseName":"\u8ff7\u4f60\u6309\u6469\u5668","declareEnglishName":"massager","declareValue":"10","weight":"450","length":"20","width":"15","height":"10","imageUrl":"commodities\/2023\/03\/d985b8e0-eb57-400c-9518-2be44d26805e","image":"commodities\/2023\/03\/d985b8e0-eb57-400c-9518-2be44d26805e"},{"state":"enabled","hasBattery":false,"SKU":"T20Y-2","category_id":7,"declareChineseName":"T20Y\u9065\u63a7\u5668","declareEnglishName":"Smart toilet remote control","declareValue":"20","weight":"190","length":"22","width":"15","height":"6","image":null},{"state":"enabled","hasBattery":true,"SKU":"Purple-3200","category_id":19,"declareChineseName":"\u9502\u7535\u6c60","declareEnglishName":"Li-ion battery","description":"rechargeable battery","declareValue":"2","weight":"92","length":"7.5","width":"4","height":"2.5","provenance":"\u4e2d\u56fd","imageUrl":"commodities\/2023\/04\/c61bac27-c1b1-478c-8c25-034a1410df3b","image":"commodities\/2023\/04\/c61bac27-c1b1-478c-8c25-034a1410df3b"},{"state":"enabled","hasBattery":true,"SKU":"ZCJRQ12V5KW51JT01V0","category_id":28,"declareChineseName":"\u9a7b\u8f66\u52a0\u70ed\u5668","declareEnglishName":"Air heater parking heater","description":"() VEVORbrand 5KW Diesel Air Heater 10L Tank Diesel Heater 12V Diesel Parking Heater Muffler with LCD Thermostat and Remote Control for RV Bus Trailer Mo","length":"47","width":"44","height":"26","weight":"7450","declareValue":"98.99","platformSKU":"ZCJRQ12V5KW51JT01V0","image":null},{"state":"enabled","hasBattery":true,"SKU":"CP2500-AM","category_id":9,"declareChineseName":"\u4fbf\u643a\u5f0f\u50a8\u80fd\u7535\u6e90","declareEnglishName":"PORTABLE POWER STATION","description":"CP2500-AM","declareValue":"1085.71","weight":"31","length":"57","width":"47.5","height":"52.5","platformSKU":"CP2500-AM","hsCode":"8507600090","provenance":"CHINA","imageUrl":"commodities\/2023\/04\/0f4728de-11aa-4673-b285-386843fe53dd","image":"commodities\/2023\/04\/0f4728de-11aa-4673-b285-386843fe53dd"},{"state":"enabled","hasBattery":false,"SKU":"H148","category_id":18,"declareChineseName":"\u6c7d\u8f66\u5de5\u5177\u5957\u88c5","declareValue":"5","weight":"1070","length":"47","width":"24","height":"4","platformSKU":"H148","provenance":"CN","imageUrl":"commodities\/2023\/04\/612ebca7-5d1b-46a2-89a5-96faa97c5a41","hsCode":"4202990000","declareEnglishName":"Car Tool Set","image":"commodities\/2023\/04\/612ebca7-5d1b-46a2-89a5-96faa97c5a41"}]
             */
            $response = $this->json('POST', 'home/commodities', $body);
            $response->assertStatus(200);

            $commodity = Commodity::query()->where('SKU', $bodyList[0]['SKU'])->first();
            $this->assertNotNull($commodity);
            $this->assertNotNull($commodity->unique_commodity_id);
        }

        // 断言是否往「唯一产品表」添加了商品
        $this->assertTrue(UniqueCommodity::query()->where('SKU', $bodyList[0]['SKU'])->exists());
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $commodities = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/commodities/115300
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/commodities/' . $commodities->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $bodyList = array(
            0 =>
                array(
                    'SKU' => 'LSLZ6',
                    'category_id' => 1,
                    'declareChineseName' => '蓝色轮子六件套',
                    'declareEnglishName' => 'DC97-16782A',
                    'description' => '烘干机配件',
                    'declareValue' => '25.00',
                    'weight' => '963.00',
                    'length' => '18.00',
                    'width' => '17.00',
                    'height' => '7.00',
                    'platformSKU' => 'LSLZ6',
                    'hsCode' => '8419909000',
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => false,
                    'state' => 'enabled',
                    'url' => null,
                    'lower_than' => null,
                    //'id' => $commodities->id,
                    'barCode' => '8186600029',
                    'image' => null,
                    'sorting_count' => 0,
                    'user_id' => 80000,
                    'created_at' => '2020-05-28T07:59:59.000000Z',
                    'updated_at' => '2023-03-11T13:17:00.000000Z',
                    'deleted_at' => null,
                    'shopify_id' => null,
                ),
            1 =>
                array(
                    'SKU' => 'MZ001-4',
                    'category_id' => 25,
                    'declareChineseName' => '风扇（粉）',
                    'declareEnglishName' => 'fan',
                    'description' => null,
                    'declareValue' => '1.00',
                    'weight' => '146.00',
                    'length' => '14.00',
                    'width' => '9.00',
                    'height' => '4.50',
                    'platformSKU' => null,
                    'hsCode' => null,
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => true,
                    'state' => 'disabled',
                    'url' => null,
                    'lower_than' => null,
                    'id' => '349104204016652288',
                    'barCode' => '8247500023',
                    'image' => null,
                    'sorting_count' => 0,
                    'user_id' => 80000,
                    'created_at' => '2022-03-28T08:23:36.000000Z',
                    'updated_at' => '2023-03-11T13:17:26.000000Z',
                    'deleted_at' => null,
                    'shopify_id' => null,
                ),
        );
        foreach ($bodyList as $body) {
            $commodities = factory(Commodity::class)->create([
                'user_id' => 80000,
            ]);
            if (isset($body['id'])) {
                $body['id'] = $commodities->id;
            }
            /**
             * url = /home/commodities/115300
             * method = PATCH
             * body = [{"SKU":"LSLZ6","category_id":2,"declareChineseName":"\u84dd\u8272\u8f6e\u5b50\u516d\u4ef6\u5957","declareEnglishName":"DC97-16782A\nDC93-00634A\n6602-001655","description":"\u70d8\u5e72\u673a\u914d\u4ef6","declareValue":"25.00","weight":"963.00","length":"18.00","width":"17.00","height":"7.00","platformSKU":"LSLZ6","hsCode":"8419909000","provenance":null,"imageUrl":null,"hasBattery":false,"state":"enabled","url":null,"lower_than":null,"id":115300,"barCode":"8186600029","image":null,"sorting_count":0,"user_id":81866,"created_at":"2020-05-28T07:59:59.000000Z","updated_at":"2023-03-11T13:17:00.000000Z","deleted_at":null,"shopify_id":null},{"SKU":"MZ001-4","category_id":25,"declareChineseName":"\u98ce\u6247\uff08\u7c89\uff09","declareEnglishName":"fan","description":null,"declareValue":"1.00","weight":"146.00","length":"14.00","width":"9.00","height":"4.50","platformSKU":null,"hsCode":null,"provenance":null,"imageUrl":null,"hasBattery":true,"state":"disabled","url":null,"lower_than":null,"id":"349104204016652288","barCode":"8247500023","image":null,"sorting_count":0,"user_id":82475,"created_at":"2022-03-28T08:23:36.000000Z","updated_at":"2023-03-11T13:17:26.000000Z","deleted_at":null,"shopify_id":null}]
             */
            $response = $this->json('PATCH', 'home/commodities/' . $commodities->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStoreFail()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $oldSKU = $commodity->SKU;

        $commodity->SKU = $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/');
        $response = $this->json('POST', 'home/commodities', $commodity->toArray());
        $response->assertExactJson([
            'message' => '条码 已存在',
            'code' => 400,
        ]);

        $commodity->barCode = $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/');
        $commodity->SKU = $oldSKU;
        $response = $this->json('POST', 'home/commodities', $commodity->toArray());
        $response->assertExactJson([
            'message' => 'SKU 已存在',
            'code' => 400,
        ]);
    }


    /**
     * 测试更新小包商品数据，SKU 验证是忽略 unique_commodit_id 相同的商品
     */
    public function testUpdateCommodityHasSameUniqueCommoditylSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000
        ]);
        // unique_commodity_id 相同的产品不提示 SKU,barCode 重复
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => $commodity->user_id,
        ]);

        $commodity->unique_commodity_id = $uniqueCommodity->id;
        $commodity->save();
        factory(Commodity::class)->create([
            'user_id' => $commodity->user_id,
            'SKU' => $commodity->SKU,
            'barCode' => $commodity->barCode,
            'unique_commodity_id' => $uniqueCommodity->id,
        ]);


        $declareValue = $this->faker->randomNumber(2);
        $data = $commodity->toArray();
        $data['declareValue'] = $declareValue;
        $this->patchJson(route('home.commodities.update', ['commodity' => $commodity->id]), $data)
            ->assertStatus(200);
        $this->assertEquals($declareValue, $commodity->fresh()->declareValue);
    }

    /**
     * 测试更新小包商品数据，SKU 验证是忽略 unique_commodit_id 相同的商品
     */
    public function testUpdateCommodityDontHasSameUniqueCommoditylSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000
        ]);
        // unique_commodity_id 相同的产品不提示 SKU,barCode 重复
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => $commodity->user_id,
        ]);

        $commodity->unique_commodity_id = $uniqueCommodity->id;
        $commodity->save();
        factory(Commodity::class)->create([
            'user_id' => $commodity->user_id,
            'SKU' => $commodity->SKU,
            'barCode' => $commodity->barCode,
        ]);

        $response = $this->patchJson(route('home.commodities.update', ['commodity' => $commodity->id]), $commodity->toArray());
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => 'SKU 已存在',
            'code' => 400,
        ]);
    }
}

<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Models\WarehouseStorageTask;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/CommoditiesController.php
 */
class CommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     */
    public function testChangeType()
    {
        $userId = 80000;
        $warehouseId = 1;
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000
            ])->id,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $userId,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'container_id' => $bulkWarehouseStorage->container_id,
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => 1,
            'count' => 1,
            'put_on_at' => now()->addDays(-1),
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'released_at' => null,
            'user_id' => $userId
        ]);
        $bodyList = array(
            0 =>
                array(
                    'count' => '1',
                    'type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities/413173429987053568/change-type
             * method = PATCH
             * body = [{"count":"1"}]
             */
            $response = $this->json('PATCH', 'bulk-service/commodities/' . $bulkCommodity->id . '/change-type', $body);
            $response->assertStatus(200);
        }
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
     * $response = $this->json('POST', 'bulk-service/commodities/batch-create', $body);
     * $response->assertStatus(422);
     * }
     * }
     * @todo 需要上传excel文件才能测试，先注释
     */

    /**
     * @return void
     */
    public function testPrint()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ids' =>
                        array(
                            0 => $bulkCommodity->id,
                        ),
                    'nums' => '1',
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities/print
             * method = GET
             * body = [{"ids":["440487317149454336"],"nums":"1","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzExMTEwLCJleHAiOjE2ODAzOTc1MTAsIm5iZiI6MTY4MDMxMTExMCwianRpIjoieEhwT3pCMk54UHMzV0hscyIsInN1YiI6IjgyODQ4IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.jHFCN0njC7VtyE3z3ARVZEL__yrBNEI13zAbS6XK4ps","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'bulk-service/commodities/print', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testEnable()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities/413943454138241024/enable
             * method = PATCH
             * body = [[]]
             */
            $response = $this->json('PATCH', 'bulk-service/commodities/' . $bulkCommodity->id . '/enable', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @group zpc-0604-zxczxczxc
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'full' => true,
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                ),
            2 =>
                array(
                    'language' => 'zh_CN',
                ),
            3 =>
                array(
                    'barCode' => 'ABHYF-WB-03S-BLUE',
                    'language' => 'zh_CN',
                ),
            4 =>
                array(
                    'g' => '1681089738413',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '2',
                    'barCode' => 'TG25BL1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities
             * method = GET
             * body = [{"full":"true"},{"perPage":"50","page":"1"},{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzE0MDc0LCJleHAiOjE2ODA0MDA0NzQsIm5iZiI6MTY4MDMxNDA3NCwianRpIjoiaFZBSlJXYzBOOHlFSlhqZiIsInN1YiI6IjgxOTI0IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-ifSWuDqBO2kdcvMicWeRdhTntcPXd0giMt7uybe6tI","language":"zh_CN"},{"barCode":"ABHYF-WB-03S-BLUE","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNDgyODM5LCJleHAiOjE2ODA1NjkyMzksIm5iZiI6MTY4MDQ4MjgzOSwianRpIjoiczFLTm9Idk9NcU5mNGg2MSIsInN1YiI6IjgxOTI0IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.vOJZso7LG5nTLlky6XyIYJ5Ot_3zq4glJ1AR_LuXwLg","language":"zh_CN"},{"g":"1681089738413","perPage":"50","page":"1","warehouseId":"2","barCode":"TG25BL1"}]
             */
            $response = $this->json('GET', 'bulk-service/commodities', $body);
            $response->assertStatus(200);
        }
    }
    /**
     * @group ExcelExport3
     * @return void
     */
    public function testIndexExcel()
    {
        $bodyList = array(
            0 =>
                array(
                    'barCode' => 'ABHYF-WB-03S-BLUE',
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities
             * method = GET
             * body = [{"full":"true"},{"perPage":"50","page":"1"},{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzE0MDc0LCJleHAiOjE2ODA0MDA0NzQsIm5iZiI6MTY4MDMxNDA3NCwianRpIjoiaFZBSlJXYzBOOHlFSlhqZiIsInN1YiI6IjgxOTI0IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-ifSWuDqBO2kdcvMicWeRdhTntcPXd0giMt7uybe6tI","language":"zh_CN"},{"barCode":"ABHYF-WB-03S-BLUE","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNDgyODM5LCJleHAiOjE2ODA1NjkyMzksIm5iZiI6MTY4MDQ4MjgzOSwianRpIjoiczFLTm9Idk9NcU5mNGg2MSIsInN1YiI6IjgxOTI0IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.vOJZso7LG5nTLlky6XyIYJ5Ot_3zq4glJ1AR_LuXwLg","language":"zh_CN"},{"g":"1681089738413","perPage":"50","page":"1","warehouseId":"2","barCode":"TG25BL1"}]
             */
            $response = $this->json('GET', 'bulk-service/commodities', $body);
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
                    'barCode' => 'X002W85I4H',
                    'SKU' => 'TOYSTRAPS',
                    'category_id' => 20,
                    'declareChineseName' => '玩具链',
                    'declareEnglishName' => 'toys straps',
                    'declareValue' => '1',
                    'weight' => '100',
                    'length' => '5',
                    'width' => '10',
                    'height' => '8',
                    'image' => null,
                ),
            1 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => false,
                    'SKU' => 'MIRROR005',
                    'barCode' => 'ZIPTO005',
                    'category_id' => 2,
                    'declareChineseName' => '浴室镜',
                    'declareEnglishName' => 'BATHROOM MIRROR',
                    'description' => '无框自调亮度1200方镜',
                    'declareValue' => '66.15',
                    'weight' => '1700',
                    'length' => '134',
                    'width' => '73',
                    'height' => '14',
                    'hsCode' => '7009910090',
                    'image' => null,
                ),
            2 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => false,
                    'barCode' => 'X003D61WHJ',
                    'SKU' => 'TY-FEN256',
                    'category_id' => 9,
                    'declareChineseName' => '椭圆256粉U盘',
                    'declareEnglishName' => 'Bolide USB flash drive 256GB Pink',
                    'declareValue' => '3',
                    'weight' => '26',
                    'length' => '12',
                    'width' => '7',
                    'height' => '1.8',
                    'imageUrl' => 'bulk-commodities/2023/04/b563b3af-195b-4bde-9e61-50f39c3c8633',
                    'image' => 'bulk-commodities/2023/04/b563b3af-195b-4bde-9e61-50f39c3c8633',
                ),
            3 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => false,
                    'SKU' => 'MIRROR010',
                    'barCode' => 'ZIPTO010',
                    'category_id' => 2,
                    'declareChineseName' => '镜柜',
                    'declareEnglishName' => 'mirror cabinet',
                    'description' => '智尚镜柜 20 28',
                    'weight' => '11500',
                    'length' => '83',
                    'width' => '63',
                    'height' => '22.5',
                    'hsCode' => '8306300000',
                    'platformSKU' => 'MIRROR010',
                    'declareValue' => '60',
                    'image' => null,
                ),
            4 =>
                array(
                    'state' => 'enabled',
                    'hasBattery' => false,
                    'SKU' => 'GLX030',
                    'category_id' => 3,
                    'declareChineseName' => '银色金属可收缩叶片风扇灯',
                    'declareEnglishName' => 'Silver Metal Retractable Ceiling Fan',
                    'description' => '银色的吊顶风扇',
                    'declareValue' => '120',
                    'imageUrl' => 'bulk-commodities/2023/04/d44cb6e0-9200-4149-913a-55cd0558d665',
                    'weight' => '16.31',
                    'length' => '52.5',
                    'width' => '52.5',
                    'height' => '27',
                    'platformSKU' => 'GLX030',
                    'barCode' => 'X003C4E7ER',
                    'provenance' => 'cn',
                    'image' => 'bulk-commodities/2023/04/d44cb6e0-9200-4149-913a-55cd0558d665',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities
             * method = POST
             * body = [{"state":"enabled","hasBattery":true,"barCode":"X002W85I4H","SKU":"TOYSTRAPS","category_id":20,"declareChineseName":"\u73a9\u5177\u94fe","declareEnglishName":"toys straps","declareValue":"1","weight":"100","length":"5","width":"10","height":"8","image":null},{"state":"enabled","hasBattery":false,"SKU":"MIRROR005","barCode":"ZIPTO005","category_id":2,"declareChineseName":"\u6d74\u5ba4\u955c","declareEnglishName":"BATHROOM MIRROR","description":"\u65e0\u6846\u81ea\u8c03\u4eae\u5ea61200\u65b9\u955c","declareValue":"66.15","weight":"1700","length":"134","width":"73","height":"14","hsCode":"7009910090","image":null},{"state":"enabled","hasBattery":false,"barCode":"X003D61WHJ","SKU":"TY-FEN256","category_id":9,"declareChineseName":"\u692d\u5706256\u7c89U\u76d8","declareEnglishName":"Bolide USB flash drive 256GB Pink","declareValue":"3","weight":"26","length":"12","width":"7","height":"1.8","imageUrl":"bulk-commodities\/2023\/04\/b563b3af-195b-4bde-9e61-50f39c3c8633","image":"bulk-commodities\/2023\/04\/b563b3af-195b-4bde-9e61-50f39c3c8633"},{"state":"enabled","hasBattery":false,"SKU":"MIRROR010","barCode":"ZIPTO010","category_id":2,"declareChineseName":"\u955c\u67dc","declareEnglishName":"mirror cabinet","description":"\u667a\u5c1a\u955c\u67dc 20 28","weight":"11500","length":"83","width":"63","height":"22.5","hsCode":"8306300000","platformSKU":"MIRROR010","declareValue":"60","image":null},{"state":"enabled","hasBattery":false,"SKU":"GLX030","category_id":3,"declareChineseName":"\u94f6\u8272\u91d1\u5c5e\u53ef\u6536\u7f29\u53f6\u7247\u98ce\u6247\u706f","declareEnglishName":"Silver Metal Retractable Ceiling Fan","description":"\u94f6\u8272\u7684\u540a\u9876\u98ce\u6247","declareValue":"120","imageUrl":"bulk-commodities\/2023\/04\/d44cb6e0-9200-4149-913a-55cd0558d665","weight":"16.31","length":"52.5","width":"52.5","height":"27","platformSKU":"GLX030","barCode":"X003C4E7ER","provenance":"cn","image":"bulk-commodities\/2023\/04\/d44cb6e0-9200-4149-913a-55cd0558d665"}]
             */
            $response = $this->json('POST', 'bulk-service/commodities', $body);
            $response->assertStatus(200);
        }
        // 断言是否往「唯一产品表」添加了商品
        $this->assertTrue(UniqueCommodity::query()->where('SKU', $bodyList[0]['SKU'])->exists());

        $bulkCommodity = BulkCommodity::query()->where('SKU', $bodyList[0]['SKU'])->first();
        $this->assertNotNull($bulkCommodity);
        $this->assertNotNull($bulkCommodity->unique_commodity_id);
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities/355269171996659712
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'bulk-service/commodities/' . $bulkCommodity->id, $body);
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
                    'barCode' => 'X003D62ZPR',
                    'SKU' => 'TY-HEI256',
                    'category_id' => 9,
                    'declareChineseName' => '椭圆256黑U盘',
                    'declareEnglishName' => 'Bolide USB flash drive 256GB black',
                    'description' => null,
                    'declareValue' => '2.00',
                    'weight' => '26.00',
                    'length' => '13.00',
                    'width' => '7.00',
                    'height' => '1.80',
                    'platformSKU' => null,
                    'hsCode' => null,
                    'provenance' => null,
                    'imageUrl' => 'bulk-commodities/2023/04/d2f82d06-de1d-4b0b-9345-e0b450d987de',
                    'hasBattery' => false,
                    'state' => 'enabled',
                    'url' => null,
                    'lower_than' => null,
                    'image' => 'bulk-commodities/2023/04/d2f82d06-de1d-4b0b-9345-e0b450d987de',
                    'sorting_count' => 0,
                    'user_id' => 80000,
                    'deprecated_storage_count' => 0,
                    'deleted_at' => null,
                    'created_at' => '2023-04-03T08:51:05.000000Z',
                    'updated_at' => '2023-04-03T08:51:05.000000Z',
                    'return_scan' => 0,
                    'total_mounted_count' => 0,
                ),
            1 =>
                array(
                    'barCode' => 'MUYI1008',
                    'SKU' => 'WF070',
                    'category_id' => 2,
                    'declareChineseName' => '浴帘',
                    'declareEnglishName' => 'Shower curtain',
                    'description' => null,
                    'declareValue' => '3.00',
                    'weight' => '380.00',
                    'length' => '25.50',
                    'width' => '19.00',
                    'height' => '3.00',
                    'platformSKU' => 'MUYI1008',
                    'hsCode' => '5902200000',
                    'provenance' => null,
                    'imageUrl' => null,
                    'hasBattery' => false,
                    'state' => 'disabled',
                    'url' => null,
                    'lower_than' => null,
                    'image' => null,
                    'sorting_count' => 0,
                    'user_id' => 80000,
                    'deprecated_storage_count' => 0,
                    'deleted_at' => null,
                    'created_at' => '2021-09-15T07:10:05.000000Z',
                    'updated_at' => '2023-03-11T13:14:10.000000Z',
                    'return_scan' => 0,
                    'total_mounted_count' => 27,
                ),
        );
        foreach ($bodyList as $body) {
            $bulkCommodity = factory(BulkCommodity::class)->create([
                'user_id' => 80000,
            ]);
            /**
             * url = /bulk-service/commodities/483557017429086208
             * method = PATCH
             * body = [{"barCode":"X003D62ZPR","SKU":"TY-HEI256","category_id":9,"declareChineseName":"\u692d\u5706256\u9ed1U\u76d8","declareEnglishName":"Bolide USB flash drive 256GB black","description":null,"declareValue":"2.00","weight":"26.00","length":"13.00","width":"7.00","height":"1.80","platformSKU":null,"hsCode":null,"provenance":null,"imageUrl":"bulk-commodities\/2023\/04\/d2f82d06-de1d-4b0b-9345-e0b450d987de","hasBattery":false,"state":"enabled","url":null,"lower_than":null,"id":"483557017429086208","image":"bulk-commodities\/2023\/04\/d2f82d06-de1d-4b0b-9345-e0b450d987de","sorting_count":0,"user_id":82283,"deprecated_storage_count":0,"deleted_at":null,"created_at":"2023-04-03T08:51:05.000000Z","updated_at":"2023-04-03T08:51:05.000000Z","return_scan":0,"total_mounted_count":0},{"barCode":"MUYI1008","SKU":"WF07","category_id":2,"declareChineseName":"\u6d74\u5e18","declareEnglishName":"Shower curtain","description":null,"declareValue":"3.00","weight":"380.00","length":"25.50","width":"19.00","height":"3.00","platformSKU":"MUYI1008","hsCode":"5902200000","provenance":null,"imageUrl":null,"hasBattery":false,"state":"disabled","url":null,"lower_than":null,"id":95717,"image":null,"sorting_count":0,"user_id":82441,"deprecated_storage_count":0,"deleted_at":null,"created_at":"2021-09-15T07:10:05.000000Z","updated_at":"2023-03-11T13:14:10.000000Z","return_scan":0,"total_mounted_count":27}]
             */
            $response = $this->json('PATCH', 'bulk-service/commodities/' . $bulkCommodity->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities/97444
             * method = DELETE
             * body = [[]]
             */
            $response = $this->json('DELETE', 'bulk-service/commodities/' . $bulkCommodity->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStorageRecords()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680311204346',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680311204346',
                    'perPage' => '50',
                    'page' => '1',
                    'multiSkuOrBarCode' => '2410B',
                ),
            2 =>
                array(
                    'g' => '1680316130541',
                    'perPage' => '50',
                    'page' => '1',
                    'multiSkuOrBarCode' => '742686554643',
                    'warehouseId' => '1',
                ),
            3 =>
                array(
                    'g' => '1680509249947',
                    'perPage' => '50',
                    'page' => '1',
                    'multiSkuOrBarCode' => '736519185586',
                    'warehouseId' => '1',
                    'changeMethod' => 'return-plan-entry',
                    'queryType' => 'in',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/commodities/storage/records
             * method = GET
             * body = [{"g":"1680311204346","perPage":"50","page":"1"},{"g":"1680311204346","perPage":"50","page":"1","queryCommodityName":"2410B"},{"g":"1680316130541","perPage":"50","page":"1","queryCommodityName":"742686554643","warehouseId":"1"},{"g":"1680509249947","perPage":"50","page":"1","queryCommodityName":"736519185586","warehouseId":"1","queryType":"return-plan-entry"}]
             */
            $response = $this->json('GET', 'bulk-service/commodities/storage/records', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStoreFail()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $oldSKU = $commodity->SKU;

        $commodity->SKU = $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/');
        $response = $this->json('POST', 'bulk-service/commodities', $commodity->toArray());
        $response->assertExactJson([
            'message' => '条码 已存在',
            'code' => 400,
        ]);

        $commodity->barCode = $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/');
        $commodity->SKU = $oldSKU;
        $response = $this->json('POST', 'bulk-service/commodities', $commodity->toArray());
        $response->assertExactJson([
            'message' => 'SKU 已存在',
            'code' => 400,
        ]);
    }
}

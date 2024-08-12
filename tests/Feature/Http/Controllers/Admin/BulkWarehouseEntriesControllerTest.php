<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\Helper;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkWarehouseEntriesController.php
 */
class BulkWarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $mock = $this->mock(Helper::class, function ($mock) {
            $mock->shouldReceive('uploadOss')->withAnyArgs()->andReturn(
                'https://cdn-assets.iannil.net/sort-images/' . date('Y') . '/' . date('m') . '/sort-image-of-' . rand(1000, 9999) . '-BA800002306040001'
            );
        });
        $this->app->instance(Helper::class, $mock);
    }

    /**
     * @return void
     */
    public function testSearch()
    {
        $entryId = 'BA827932303150018';
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $warehouseEntry->entryId = $entryId;
        $warehouseEntry->state = BulkWarehouseEntry::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $bodyList = array(
            0 =>
                array(
                    'id' => $entryId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-warehouse-entries/search
             * method = GET
             * body = [{"id":"BA827932303150018"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testPrint()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-warehouse-entries/476647656731578368/print
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNjIyMDk2LCJleHAiOjE2ODA3MDg0OTYsIm5iZiI6MTY4MDYyMjA5NiwianRpIjoiRGV0N0ZqdUdnM2lUV2cyRCIsInN1YiI6IjQ1IiwicHJ2IjoiZDQ1ZjRkYjY4OGNiN2VjZTk3MjY1ZmFkYTBjY2FiYTlhNWMxYjdkZiJ9.jqdDKqbbgGTBF68q8YvGpnA0wWsVEw5UaUi9UdxIqjw","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries/' . $warehouseEntry->id . '/print', $body);
            $response->assertStatus(200);
        }
    }
    public function testPrintWithErrorId()
    {
        $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries/' . $this->faker->numberBetween(1, 9999999) . '/print');
        $response->assertStatus(404);
    }

    /**
     * @return void
     */
    public function testCountDetail()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680677306041',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-warehouse-entries/356746082358792192/count-tail
             * method = GET
             * body = [{"g":"1680677306041"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries/' . $warehouseEntry->id . '/count-tail', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeState()
    {
        $ids = [];
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $warehouseEntry->state = BulkWarehouseEntry::STATE_CONFIRMED;
        $warehouseEntry->save();
        $ids[] = $warehouseEntry->id;
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $warehouseEntry->state = BulkWarehouseEntry::STATE_RESERVED;
        $warehouseEntry->save();
        $ids[] = $warehouseEntry->id;
        $bodyList = array(
            0 =>
                array(
                    'event' => 'approved',
                ),
            1 =>
                array(
                    'urlPrefix' => '/admin/bulk-warehouse-entries',
                    'reservationId' => '486362772096028672',
                    'id' => '471962674738106368',
                    'event' => 'cancel_reserved',
                ),
        );
        foreach ($bodyList as $k => $body) {
            /**
             * url = /admin/bulk-warehouse-entries/472247043646164992/change-state
             * method = PATCH
             * body = [{"event":"approved"},{"urlPrefix":"\/admin\/bulk-warehouse-entries","reservationId":"486362772096028672","id":"471962674738106368","event":"cancel_reserved"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/bulk-warehouse-entries/' . $ids[$k] . '/change-state', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680311058170',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680311058170',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => 'BA820392303030001',
                    'warehouseId' => '2',
                ),
            2 =>
                array(
                    'g' => '1680460088273',
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => '82793',
                ),
            3 =>
                array(
                    'g' => '1680677306043',
                    'perPage' => '50',
                    'page' => '1',
                    'trackingNumber' => null,
                    'warehouseId' => '1',
                    'entryId' => 'BA819482204180141',
                ),
            4 =>
                array(
                    'g' => '1680848353895',
                    'perPage' => '50',
                    'page' => '1',
                    'trackingNumber' => null,
                    'warehouseId' => '1',
                    'entryId' => null,
                    'userId' => '81948',
                ),
            5 =>
                array(
                    'g' => '1680848353895',
                    'perPage' => '50',
                    'page' => '1',
                    'trackingNumber' => null,
                    'warehouseId' => '1',
                    'entryId' => null,
                    'userId' => '81948',
                    'state' => 'on_shelves',
                ),
            6 =>
                array(
                    'entryId' => 'BA823622303150001',
                    'warehouseId' => '2',
                ),
            7 =>
                array(
                    'g' => '1682577449014',
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => '82124',
                    'warehouseId' => '11',
                    'state' => 'shipping',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-warehouse-entries
             * method = GET
             * body = [{"g":"1680311058170","perPage":"50","page":"1"},{"g":"1680311058170","perPage":"50","page":"1","entryId":"BA820392303030001","warehouseId":"2"},{"g":"1680460088273","perPage":"50","page":"1","userId":"82793"},{"g":"1680677306043","perPage":"50","page":"1","trackingNumber":null,"warehouseId":"1","entryId":"BA819482204180141"},{"g":"1680848353895","perPage":"50","page":"1","trackingNumber":null,"warehouseId":"1","entryId":null,"userId":"81948"},{"g":"1680848353895","perPage":"50","page":"1","trackingNumber":null,"warehouseId":"1","entryId":null,"userId":"81948","state":"on_shelves"},{"entryId":"BA823622303150001","warehouseId":"2"},{"g":"1682577449014","perPage":"50","page":"1","userId":"82124","warehouseId":"11","state":"shipping"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-warehouse-entries/469778818463305728
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries/' . $warehouseEntry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShowDeleted()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $warehouseEntry->delete();

        $response = $this->adminSignIn()->json('GET', 'admin/bulk-warehouse-entries/' . $warehouseEntry->id);
        $response->assertExactJson([
            'data' => [],
            'meta' => [],
            'message' => '入库单已删除',
            'code' => 400,
        ]);
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-warehouse-entries/489656265589526528
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/bulk-warehouse-entries/' . $warehouseEntry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     * @deprecated 大宗改为先清点后上架，这里的测试流程已经不适用了，会在对应的清点 和上架中测试
     */
//    public function testDoPutAway()
//    {
//        $bodyList = [];
//        $bodyMockReturn = [];
//        $warehouseId = 1;
//        $isTruck = false;
//        $isTransport = false;
//        $count = 1;
//        $userId = 80000;
//        $commodity = factory(BulkCommodity::class)->create([
//            'user_id' => $userId
//        ]);
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $userId,
//            'warehouse_id' => $warehouseId,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//        // 已上架数据
//        $onShelfEntry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $onShelfEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $onShelfEntry->id,
//            'boxId' => 1,
//        ]);
//        factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $onShelfEntryBox->id,
//        ]);
//        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
//        // 已上架数据结束
//
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $commodity->barCode,
//                    'count' => $count
//                ],
//            ],
//            $warehouseId,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            $isTruck,
//            $isTransport
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        //$box->setMeta('entryBoxIds', $box['entryBoxIds']);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => $warehouseId,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'source' => $box->sourceFrom(),
//            'user_id' => $userId
//        ]);
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//        $bodyMockReturn[] = [['container_id' => $bulkWarehouseStorage->id]];
//        $bodyList[] = array(
//            'id' => $warehouseEntry->id,
//            'boxItems' =>
//                array(
//                    0 =>
//                        array(
//                            'id' => $warehouseEntryBoxItem->id,
//                            'count' => $count,
//                            'commodity_id' => $commodity->id,
//                            'box_id' => $warehouseEntryBox->id,
//                        ),
//                ),
//            'isTruck' => $isTruck,
//            'isTransport' => $isTransport,
//            'containerStandard' => null,
//        );
//
//        /*******************场景二*************************/
//        $commodity = factory(BulkCommodity::class)->create([
//            'user_id' => $userId
//        ]);
//        // 已上架数据
//        $onShelfEntry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $onShelfEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $onShelfEntry->id,
//            'boxId' => 1,
//        ]);
//        factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $onShelfEntryBox->id,
//        ]);
//        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
//        // 已上架数据结束
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $userId,
//            'warehouse_id' => $warehouseId,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $commodity->barCode,
//                    'count' => $count
//                ],
//            ],
//            $warehouseId,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            $isTruck,
//            $isTransport
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        //$box->setMeta('entryBoxIds', $box['entryBoxIds']);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => $warehouseId,
//            'type' => BulkWarehouseStorage::TYPE_TRUCK,
//            'source' => $box->sourceFrom(),
//            'user_id' => null,
//        ]);
//
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//        $bodyMockReturn[] = [[
//            'container_id' => $bulkWarehouseStorage->container_id,
//        ]];
//        $bodyList[] = array(
//            'id' => $warehouseEntry->id,
//            'boxItems' =>
//                array(
//                    0 =>
//                        array(
//                            'id' => $warehouseEntryBoxItem->id,
//                            'count' => 1,
//                            'commodity_id' => $commodity->id,
//                            'box_id' => $warehouseEntryBox->id,
//                        ),
//                ),
//            'isTruck' => true,
//            'isTransport' => false,
//            'hasLiveUnloadingCharge' => false,
//            'containerStandard' => '40HQ',
//            'arrivedTruckCount' => 1,
//        );
//
//        /********************场景三**********************************/
//        $commodity = factory(BulkCommodity::class)->create([
//            'user_id' => $userId
//        ]);
//        // 已上架数据
//        $onShelfEntry = factory(BulkWarehouseEntry::class)->create([
//            'warehouse_id' => 1,
//        ]);
//        $onShelfEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $onShelfEntry->id,
//            'boxId' => 1,
//        ]);
//        factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $onShelfEntryBox->id,
//        ]);
//        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
//        // 已上架数据结束
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $userId,
//            'warehouse_id' => $warehouseId,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $commodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $commodity->barCode,
//                    'count' => $count
//                ],
//            ],
//            $warehouseId,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            $isTruck,
//            $isTransport
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        //$box->setMeta('entryBoxIds', $box['entryBoxIds']);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => $warehouseId,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'source' => $box->sourceFrom(),
//            'user_id' => null
//        ]);
//
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//        $bodyMockReturn[] = [['container_id' => $bulkWarehouseStorage->container_id]];
//        $bodyList[] = array(
//            'id' => $warehouseEntry->id,
//            'boxItems' =>
//                array(
//                    0 =>
//                        array(
//                            'id' => $warehouseEntryBoxItem->id,
//                            'count' => 1,
//                            'commodity_id' => $commodity->id,
//                            'box_id' => $warehouseEntryBox->id,
//                        ),
//                ),
//            'isTruck' => false,
//            'isTransport' => false,
//            'hasLiveUnloadingCharge' => false,
//            'containerStandard' => null,
//        );
//
//        foreach ($bodyList as $k => $body) {
//            /**
//             * url = /admin/bulk-warehouse-entries/put-away
//             * method = POST
//             * body = [{"id":"476532632038019072","boxItems":[{"id":"476532632088350720","count":244,"commodity_id":"413145251637760000","box_id":"476532632071573504"}],"isTruck":false,"isTransport":false,"containerStandard":null},{"id":"476647656731578368","boxItems":[{"id":"485013442529464320","count":96,"commodity_id":94607,"box_id":"485013442365886464"},{"id":"485013442512687104","count":60,"commodity_id":94606,"box_id":"485013442365886464"},{"id":"485013442495909888","count":55,"commodity_id":94609,"box_id":"485013442365886464"},{"id":"485013442479132672","count":85,"commodity_id":94610,"box_id":"485013442365886464"},{"id":"485013442462355456","count":50,"commodity_id":94613,"box_id":"485013442365886464"},{"id":"485013442445578240","count":120,"commodity_id":94612,"box_id":"485013442365886464"},{"id":"485013442424606720","count":10,"commodity_id":97479,"box_id":"485013442365886464"},{"id":"485013442403635200","count":60,"commodity_id":97478,"box_id":"485013442365886464"},{"id":"485013442567213056","count":1,"commodity_id":"375543676316815360","box_id":"485013442550435840"},{"id":"485013442600767488","count":3,"commodity_id":"375543677516386304","box_id":"485013442583990272"},{"id":"485013442634321920","count":3,"commodity_id":"375543678791454720","box_id":"485013442617544704"},{"id":"485013442760151040","count":2,"commodity_id":"476659140186476544","box_id":"485013442655293440"},{"id":"485013442743373824","count":2,"commodity_id":"476659024113307648","box_id":"485013442655293440"},{"id":"485013442726596608","count":2,"commodity_id":"476658099806146560","box_id":"485013442655293440"},{"id":"485013442709819392","count":2,"commodity_id":"476657935947272192","box_id":"485013442655293440"},{"id":"485013442688847872","count":3,"commodity_id":"481807825333522432","box_id":"485013442655293440"},{"id":"485013442672070656","count":3,"commodity_id":"481807981604900864","box_id":"485013442655293440"},{"id":"485013442793705472","count":1,"commodity_id":"476656108937809920","box_id":"485013442776928256"},{"id":"485013442823065600","count":1,"commodity_id":"476655703021457408","box_id":"485013442810482688"},{"id":"485013442860814336","count":3,"commodity_id":"476656347014893568","box_id":"485013442844037120"},{"id":"485013442894368768","count":3,"commodity_id":"476656582697029632","box_id":"485013442881785856"}],"isTruck":true,"isTransport":false,"hasLiveUnloadingCharge":false,"containerStandard":"40HQ","arrivedTruckCount":42},{"id":"449471610806734848","boxItems":[{"id":"449473450965340160","count":1,"commodity_id":"437888365828902912","box_id":"449473450931785728"},{"id":"449473451007283200","count":1,"commodity_id":"437888365828902912","box_id":"449473450990505984"},{"id":"449473451045031936","count":1,"commodity_id":"437888365828902912","box_id":"449473451028254720"},{"id":"449473451082780672","count":1,"commodity_id":"437888365828902912","box_id":"449473451066003456"},{"id":"449473451120529408","count":1,"commodity_id":"437888365828902912","box_id":"449473451103752192"},{"id":"449473451162472448","count":1,"commodity_id":"437888365828902912","box_id":"449473451141500928"},{"id":"449473451200221184","count":1,"commodity_id":"437888365828902912","box_id":"449473451179249664"},{"id":"449473451237969920","count":1,"commodity_id":"437888365828902912","box_id":"449473451216998400"},{"id":"449473451275718656","count":1,"commodity_id":"437888365828902912","box_id":"449473451254747136"},{"id":"449473451313467392","count":1,"commodity_id":"437888365828902912","box_id":"449473451292495872"},{"id":"449473451351216128","count":1,"commodity_id":"437888365828902912","box_id":"449473451334438912"},{"id":"449473451393159168","count":1,"commodity_id":"437888365828902912","box_id":"449473451372187648"},{"id":"449473451430907904","count":1,"commodity_id":"437888365828902912","box_id":"449473451414130688"},{"id":"449473451468656640","count":1,"commodity_id":"437888365828902912","box_id":"449473451451879424"},{"id":"449473451506405376","count":1,"commodity_id":"437888365828902912","box_id":"449473451485433856"},{"id":"449473451560931328","count":1,"commodity_id":"437888365828902912","box_id":"449473451544154112"},{"id":"449473451611262976","count":1,"commodity_id":"437888365828902912","box_id":"449473451590291456"},{"id":"449473451661594624","count":1,"commodity_id":"437888365828902912","box_id":"449473451636428800"},{"id":"449473451711926272","count":1,"commodity_id":"437888365828902912","box_id":"449473451690954752"},{"id":"449473451762257920","count":1,"commodity_id":"437888365828902912","box_id":"449473451737092096"},{"id":"449473451812589568","count":1,"commodity_id":"437888365828902912","box_id":"449473451791618048"},{"id":"449473451862921216","count":1,"commodity_id":"437888365828902912","box_id":"449473451841949696"},{"id":"449473451904864256","count":1,"commodity_id":"437888365828902912","box_id":"449473451888087040"},{"id":"449473451951001600","count":1,"commodity_id":"437888365828902912","box_id":"449473451925835776"},{"id":"449473452005527552","count":1,"commodity_id":"437888365828902912","box_id":"449473451984556032"},{"id":"449473452047470592","count":1,"commodity_id":"437888365828902912","box_id":"449473452026499072"},{"id":"449473452093607936","count":1,"commodity_id":"437888365828902912","box_id":"449473452072636416"},{"id":"449473452139745280","count":1,"commodity_id":"437888365828902912","box_id":"449473452114579456"},{"id":"449473452185882624","count":1,"commodity_id":"437888365828902912","box_id":"449473452160716800"},{"id":"449473452257185792","count":1,"commodity_id":"437888365828902912","box_id":"449473452219437056"},{"id":"449473452294934528","count":1,"commodity_id":"437888365828902912","box_id":"449473452273963008"},{"id":"449473452332683264","count":1,"commodity_id":"437888365828902912","box_id":"449473452311711744"},{"id":"449473452370432000","count":1,"commodity_id":"437888365828902912","box_id":"449473452353654784"},{"id":"449473452412375040","count":1,"commodity_id":"437888365828902912","box_id":"449473452391403520"},{"id":"449473452450123776","count":1,"commodity_id":"437888365828902912","box_id":"449473452429152256"},{"id":"449473452487872512","count":1,"commodity_id":"437888365828902912","box_id":"449473452471095296"},{"id":"449473452525621248","count":1,"commodity_id":"437888365828902912","box_id":"449473452508844032"},{"id":"449473452567564288","count":1,"commodity_id":"437888365828902912","box_id":"449473452546592768"},{"id":"449473452605313024","count":1,"commodity_id":"437888365828902912","box_id":"449473452588535808"},{"id":"449473452655644672","count":1,"commodity_id":"437888365828902912","box_id":"449473452622090240"},{"id":"449473452693393408","count":1,"commodity_id":"437888365828902912","box_id":"449473452672421888"},{"id":"449473452735336448","count":1,"commodity_id":"437888365828902912","box_id":"449473452714364928"},{"id":"449473452773085184","count":1,"commodity_id":"437888365828902912","box_id":"449473452756307968"},{"id":"449473452815028224","count":1,"commodity_id":"437888365828902912","box_id":"449473452794056704"},{"id":"449473452848582656","count":1,"commodity_id":"437888365828902912","box_id":"449473452831805440"},{"id":"449473452886331392","count":1,"commodity_id":"437888365828902912","box_id":"449473452869554176"},{"id":"449473452924080128","count":1,"commodity_id":"437888365828902912","box_id":"449473452907302912"},{"id":"449473452961828864","count":1,"commodity_id":"437888365828902912","box_id":"449473452940857344"},{"id":"449473453003771904","count":1,"commodity_id":"437888365828902912","box_id":"449473452986994688"},{"id":"449473453045714944","count":1,"commodity_id":"437888365828902912","box_id":"449473453024743424"},{"id":"449473453100240896","count":1,"commodity_id":"437888365828902912","box_id":"449473453079269376"},{"id":"449473453142183936","count":1,"commodity_id":"437888365828902912","box_id":"449473453121212416"},{"id":"449473453179932672","count":1,"commodity_id":"437888365828902912","box_id":"449473453158961152"},{"id":"449473453217681408","count":1,"commodity_id":"437888365828902912","box_id":"449473453196709888"},{"id":"449473453251235840","count":1,"commodity_id":"437888365828902912","box_id":"449473453234458624"},{"id":"449473453297373184","count":1,"commodity_id":"437888365828902912","box_id":"449473453272207360"},{"id":"449473453330927616","count":1,"commodity_id":"437888365828902912","box_id":"449473453314150400"},{"id":"449473453381259264","count":1,"commodity_id":"437888365828902912","box_id":"449473453360287744"},{"id":"449473453419008000","count":1,"commodity_id":"437888365828902912","box_id":"449473453398036480"},{"id":"449473453456756736","count":1,"commodity_id":"437888365828902912","box_id":"449473453439979520"}],"isTruck":false,"isTransport":false,"hasLiveUnloadingCharge":false,"containerStandard":null}]
//             */
//            $response = $this->adminSignIn()->json('POST', 'admin/bulk-warehouse-entries/put-away', $body);
//            $response->assertStatus(200);
//        }
//    }

    /**
     * @return void
     */
    public function testWarehouseCommodities()
    {
        $bodyList = array(
            0 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => '82294',
                ),
            2 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => '82294',
                    'barCode' => 'A33B-B、',
                ),
            3 =>
                array(
                    'perPage' => '50',
                    'page' => '1',
                    'barCode' => '774144574184',
                    'warehouseId' => '2',
                    'queryCommodityName' => '774144574184',
                ),
            4 =>
                array(
                    'commit' => 'commit',
                    'page' => '1',
                    'entry_id' => null,
                    'user_id' => '82770',
                    'perPage' => '50',
                    'barCode' => 'STARBRAND MIRROR 008',
                ),
            5 =>
                array(
                    'commit' => 'commit',
                    'page' => '1',
                    'entry_id' => null,
                    'user_id' => '82770',
                    'perPage' => '50',
                    'barCode' => null,
                    'userId' => '82770',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-commodities-stock
             * method = GET
             * body = [{"perPage":"50","page":"1"},{"perPage":"50","page":"1","userId":"82294"},{"perPage":"50","page":"1","userId":"82294","barCode":"A33B-B\u3001"},{"perPage":"50","page":"1","barCode":"774144574184","warehouseId":"2","queryCommodityName":"774144574184"},{"commit":"commit","page":"1","entry_id":null,"user_id":"82770","perPage":"50","barCode":"STARBRAND MIRROR 008"},{"commit":"commit","page":"1","entry_id":null,"user_id":"82770","perPage":"50","barCode":null,"userId":"82770"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-commodities-stock', $body);
            $response->assertStatus(200);
        }
    }
}

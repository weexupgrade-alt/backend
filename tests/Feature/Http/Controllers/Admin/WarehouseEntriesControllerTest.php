<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/WarehouseEntriesController.php
 */
class WarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testSearch()
    {
        $warehouseEntry = factory(WarehouseEntry::class)->create();
        $warehouseEntry->state = WarehouseEntry::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $bodyList = array(
            0 =>
                array(
                    'id' => $warehouseEntry->entryId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries/search
             * method = GET
             * body = [{"id":"A822852302270002"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-entries/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDoPutAway()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);

        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $warehouseEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $warehouseStorage = factory(WarehousesStorage::class, 100)->create([
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);
        $this->mockDispatch($warehouseStorage->toArray(), []);
        $bodyList = [
            [
                'id' => $entry->id,
                'commodities' => [
                    [
                        'id' => $commodity1->id,
                        'count' => '79',
                        'unqualified_count' => 0,
                        'boxid' => $warehouseEntryBox->id,
                    ],
                    [
                        'id' => $commodity2->id,
                        'count' => '79',
                        'unqualified_count' => 0,
                        'boxid' => $warehouseEntryBox->id,
                    ],
                ],
                'containerStandard' => null,
                'hasLiveUnloadingCharge' => false,
            ],
        ];
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries/put-away
             * method = POST
             * body = [{"id":"470805417593802752","commodities":[{"id":"466491666149281792","count":"79","unqualified_count":0,"boxid":"470807229747040256"}],"containerStandard":null,"hasLiveUnloadingCharge":false}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/warehouse-entries/put-away', $body);
            $response->assertStatus(200);
        }

        // 校验 commodity1 和  commodity2 的出入库日志，应当都有 request_id ,且相同
        $log1 = WarehouseInventoryLog::query()->where('commodity_id', $commodity1->id)->latest()->first();
        $log2 = WarehouseInventoryLog::query()->where('commodity_id', $commodity2->id)->latest()->first();
        $this->assertEquals($log1->request_id, $log2->request_id);
    }

    /**
     * @return void
     */
    public function testPrint()
    {
        $entry = factory(WarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries/480308596404523008/print
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwNTI1ODA5LCJleHAiOjE2ODA2MTIyMDksIm5iZiI6MTY4MDUyNTgwOSwianRpIjoiWkRLSGVQWG96Wm5ZaXd2eCIsInN1YiI6IjQxMDUzMzIwNzY1ODg2MDU0NCIsInBydiI6ImQ0NWY0ZGI2ODhjYjdlY2U5NzI2NWZhZGEwY2NhYmE5YTVjMWI3ZGYifQ.AhsIAl0SK_BHrPSdSqRF-ArrQAM1Mb3mV5yvb9UIJH4","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-entries/' . $entry->id . '/print', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChangeState()
    {
        $entry = factory(WarehouseEntry::class)->create();
        $entry->state = WarehouseEntry::STATE_CONFIRMED;
        $entry->save();
        $bodyList = array(
            0 =>
                array(
                    'event' => 'approved',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries/470805417593802752/change-state
             * method = PATCH
             * body = [{"event":"approved"}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/warehouse-entries/' . $entry->id . '/change-state', $body);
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
                    'g' => '1680311046801',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680311046801',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => 'BA820392303030001',
                ),
            2 =>
                array(
                    'g' => '1680311046801',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => 'BA820392303030001',
                    'warehouseId' => '2',
                ),
            3 =>
                array(
                    'g' => '1680746769928',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '1',
                    'userId' => '82199',
                    'trackingNumber' => 'A821992302210001',
                ),
            4 =>
                array(
                    'g' => '1680834253398',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '1',
                    'state' => 'shipping',
                ),
            5 =>
                array(
                    'g' => '1680834340240',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '1',
                    'state' => 'shipping',
                    'entryType' => 'express',
                    'entryId' => 'A817162301100027',
                ),
            6 =>
                array(
                    'g' => '1680834340240',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'state' => null,
                    'entryType' => null,
                    'entryId' => 'A817162301100027',
                ),
            7 =>
                array(
                    'g' => '1680836119914',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'state' => null,
                    'entryType' => null,
                    'entryId' => 'A817162301100027',
                ),
            8 =>
                array(
                    'g' => '1680836119914',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'state' => null,
                    'entryType' => null,
                    'entryId' => 'A817162301100027',
                ),
            9 =>
                array(
                    'entryId' => 'A822652304090001',
                    'warehouseId' => '3',
                ),
            10 =>
                array(
                    'g' => '1680834340240',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'state' => null,
                    'entryType' => null,
                    'entryId' => 'A817162301100027',
                ),
            11 =>
                array(
                    'g' => '1680836119914',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'state' => null,
                    'entryType' => null,
                    'entryId' => 'A817162301100027',
                ),
            12 =>
                array(
                    'g' => '1680836119914',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'state' => null,
                    'entryType' => null,
                    'entryId' => 'A817162301100027',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries
             * method = GET
             * body = [{"g":"1680311046801","perPage":"50","page":"1"},{"g":"1680311046801","perPage":"50","page":"1","entryId":"BA820392303030001"},{"g":"1680311046801","perPage":"50","page":"1","entryId":"BA820392303030001","warehouseId":"2"},{"g":"1680746769928","perPage":"50","page":"1","warehouseId":"1","userId":"82199","trackingNumber":"A821992302210001"},{"g":"1680834253398","perPage":"50","page":"1","warehouseId":"1","state":"shipping"},{"g":"1680834340240","perPage":"50","page":"1","warehouseId":"1","state":"shipping","entryType":"express","entryId":"A817162301100027"},{"g":"1680834340240","perPage":"50","page":"1","warehouseId":"11","state":null,"entryType":null,"entryId":"A817162301100027"},{"g":"1680836119914","perPage":"50","page":"1","warehouseId":"11","state":null,"entryType":null,"entryId":"A817162301100027"},{"g":"1680836119914","perPage":"50","page":"1","warehouseId":"11","state":null,"entryType":null,"entryId":"A817162301100027"},{"entryId":"A822652304090001","warehouseId":"3"},{"g":"1680834340240","perPage":"50","page":"1","warehouseId":"11","state":null,"entryType":null,"entryId":"A817162301100027"},{"g":"1680836119914","perPage":"50","page":"1","warehouseId":"11","state":null,"entryType":null,"entryId":"A817162301100027"},{"g":"1680836119914","perPage":"50","page":"1","warehouseId":"11","state":null,"entryType":null,"entryId":"A817162301100027"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-entries', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $entry = factory(WarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries/466801950025977856
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehouse-entries/' . $entry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $entry = factory(WarehouseEntry::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehouse-entries/481298945205735424
             * method = DELETE
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('DELETE', 'admin/warehouse-entries/' . $entry->id, $body);
            $response->assertStatus(200);
        }
    }
}

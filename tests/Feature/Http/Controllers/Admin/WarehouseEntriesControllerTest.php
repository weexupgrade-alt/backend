<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\InboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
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
        $warehouseEntry = factory(InboundOrder::class)->create();
        $warehouseEntry->state = InboundOrder::STATE_ON_SHELVES;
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
    public function testPrint()
    {
        $entry = factory(InboundOrder::class)->create();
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

    public function testPrintWithErrorId()
    {
        $response = $this->adminSignIn()->json('GET', 'admin/warehouse-entries/' . $this->faker->numberBetween(1, 9999999) . '/print');
        $response->assertStatus(403);
    }

    /**
     * @return void
     */
    public function testChangeState()
    {
        $entry = factory(InboundOrder::class)->create();
        $entry->state = InboundOrder::STATE_CONFIRMED;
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
        $entry = factory(InboundOrder::class)->create();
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
        $entry = factory(InboundOrder::class)->create();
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

    /**
     * @test
     * @group admin-warehouse-entries
     * @return void
     */
    public function testspreadBatchDelete(): void
    {
        $arrData = [
            'ware1' => factory(InboundOrder::class)->create([
                'user_id' => 80000,
                'trackingNumber' => 'test_kuaidi_0001',
                'warehouse_id' => 1,
            ]),
            'ware2' => factory(InboundOrder::class)->create([
                'user_id' => 80000,
                'trackingNumber' => 'test_kuaidi_0002',
                'warehouse_id' => 1,
            ])
        ];

        $requestData = [
            'state' => InboundOrder::STATE_DRAFT,
            'ids' => [
                $arrData['ware1']->id,
                $arrData['ware2']->id,
            ],
        ];

        $response = $this->adminSignIn()->delete(route('admin.warehouse-entries.spread-batch-delete', $requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['totalTargetNum']);

        unset($requestData['state']);
        $response = $this->adminSignIn()->delete(route('admin.warehouse-entries.spread-batch-delete', $requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals('状态字段为必填项。', $content['message']);

        $requestData['state'] = InboundOrder::STATE_ON_SHELVES;
        $response = $this->adminSignIn()->delete(route('admin.warehouse-entries.spread-batch-delete', $requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals('请先选择合适的状态。', $content['message']);
    }
}

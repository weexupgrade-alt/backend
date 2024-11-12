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

}

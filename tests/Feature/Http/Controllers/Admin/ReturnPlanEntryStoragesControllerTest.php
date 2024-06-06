<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnPlanEntryStoragesController.php
 */
class ReturnPlanEntryStoragesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $user = null;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::query()->first();
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680483298478',
                    'commit' => 'commit',
                    'page' => '1',
                    'perPage' => '10',
                ),
            1 =>
                array(
                    'g' => '1680531764352',
                    'commit' => 'commit',
                    'page' => '1',
                    'user_id' => '81948',
                    'multiSkuOrBarCode' => '8194800021',
                    'perPage' => '10',
                ),
            2 =>
                array(
                    'g' => '1680597179064',
                    'commit' => 'commit',
                    'page' => '1',
                    'warehouseId' => '11',
                    'user_id' => '81764',
                    'container_id' => 'AL15',
                    'perPage' => '10',
                ),
            3 =>
                array(
                    'g' => '1680824744480',
                    'commit' => 'commit',
                    'page' => '1',
                    'multiSkuOrBarCode' => '469623679203020800,8194800021',
                    'perPage' => '10',
                ),
            4 =>
                array(
                    'g' => '1681492226845',
                    'commit' => 'commit',
                    'page' => '1',
                    'warehouseId' => '11',
                    'multiSkuOrBarCode' => null,
                    'user_id' => 81001,
                    'tracking' => 'bulk_warehouse_entry-BA827552302090010',
                    'perPage' => '10',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entry-storage
             * method = GET
             * body = [{"g":"1680483298478","commit":"commit","page":"1","perPage":"10"},{"g":"1680531764352","commit":"commit","page":"1","user_id":"81948","entry_id":"8194800021","perPage":"10"},{"g":"1680597179064","commit":"commit","page":"1","warehouseId":"11","user_id":"81764","container_id":"AL15","perPage":"10"},{"g":"1680824744480","commit":"commit","page":"1","entry_id":"469623679203020800","perPage":"10"},{"g":"1681492226845","commit":"commit","page":"1","warehouseId":"11","entry_id":null,"user_id":null,"tracking":"bulk_warehouse_entry-BA827552302090010","perPage":"10"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entry-storage', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testWarehouseStorage()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680531771171',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680531771171',
                    'perPage' => '50',
                    'page' => '1',
                    'container_id' => 'RL39',
                ),
            2 =>
                array(
                    'g' => '1680580826882',
                    'perPage' => '50',
                    'page' => '1',
                    'container_id' => 'RL66',
                    'warehouseId' => '2',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehousestorage
             * method = GET
             * body = [{"g":"1680531771171","perPage":"50","page":"1"},{"g":"1680531771171","perPage":"50","page":"1","container_id":"RL39"},{"g":"1680580826882","perPage":"50","page":"1","container_id":"RL66","warehouseId":"2"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehousestorage', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDeletePlan()
    {
        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerBox = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $containerBox->id,
        ]);
        factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkStorageBox->container->id,
            'released_at' => null,
            'user_id' => $bulkStorageBox->container->user_id,
        ]);

        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'mounted_count' => 1,
            'warehouse_id' => 1,
        ]);
        $bulkCommodity->addWarehouseMountedCount(1, $boxItem->warehouse_id);

        $bodyList = array(
            0 =>
                array(
                    'ids' => $bulkStorageBox->id,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/warehousestorage/retun-plan-delete
             * method = GET
             * body = [{"ids":"357202847097556992"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/warehousestorage/retun-plan-delete', $body);
            $response->assertStatus(200);
        }
    }
}

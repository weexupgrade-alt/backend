<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BulkScatteredPutAwayController.php
 */
class BulkScatteredPutAwayControllerTest extends FeatureTestCase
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
    public function testQuery()
    {
        $warehouseId = 1;
        $barCode = 'Y-901-3M';
        $commodity = factory(BulkCommodity::class)->create([
            'barCode' => $barCode
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
            'mounted_count' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'warehouseId' => $warehouseId,
                    'barCode' => $barCode,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scattered-query
             * method = GET
             * body = [{"warehouseId":"2","barCode":"Y-901-3M"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/bulk-scattered-query', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testChange()
    {
        $warehouseId = 1;
        $commodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => 80000,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'box_id' => $bulkStorageBox->id,
            'commodity_id' => $commodity->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'container_id' => $bulkWarehouseStorage->id,
                    'count' => 1,
                    'change-method' => 'add',
                    'commodity_id' => $commodity->id,
                    'warehouse_id' => $warehouseId,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/bulk-scattered-change
             * method = POST
             * body = [{"container_id":4727,"count":1,"change-method":"add","commodity_id":"446899636272238592","warehouse_id":2},{"change-method":"add","count":2,"commodity_id":"401193033716076544","warehouse_id":2}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/bulk-scattered-change', $body);
            $response->assertStatus(200);
        }
    }
}

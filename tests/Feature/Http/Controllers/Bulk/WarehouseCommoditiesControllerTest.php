<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
    }

    /**
     * @return void
     * @group ExcelExport
     */
    public function testIndex()
    {
        $warehouse = Warehouse::query()->first();
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 初始化非转运库存 100
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => $warehouse->id,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
                ]),
            ]),
            'mounted_count' => 88,
        ]);

        // 初始化转运库存 200
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => $warehouse->id,
                    'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
                ]),
            ]),
            'mounted_count' => 99,
        ]);

        // 初始化分拣锁定库存 10
        BulkCommodityWarehouse::updateOrCreate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $warehouse->id,
        ], [
            'sorting_count' => 10
        ]);

        // 初始化一个没有库存的大宗商品
        $bulkCommodityWithoutStorage = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $bodyList = array(
            0 =>
                array(
                    'warehouseId' => $warehouse->id,
                    'exportExcel' => true,
                    'token' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNTY5MDUxLCJleHAiOjE2ODA2NTU0NTEsIm5iZiI6MTY4MDU2OTA1MSwianRpIjoibDd2aEJTdEt4dHVvaHVheCIsInN1YiI6IjgyMjg5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.8g_5AAOdnr1K5n9WoDsCqmvQJYCcl3HZ4UeGdAT3Eyg',
                    'language' => 'zh_CN',
                )
        );
        foreach ($bodyList as $body) {
            /**
             * url = /bulk-service/warehouse-commodities
             * method = HEAD
             * body = [{"warehouseId":"2","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNTY5MDUxLCJleHAiOjE2ODA2NTU0NTEsIm5iZiI6MTY4MDU2OTA1MSwianRpIjoibDd2aEJTdEt4dHVvaHVheCIsInN1YiI6IjgyMjg5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.8g_5AAOdnr1K5n9WoDsCqmvQJYCcl3HZ4UeGdAT3Eyg","language":"zh_CN"},{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL3VzZXJzLzgyNzU1L2xvZ2luIiwiaWF0IjoxNjgxNDU0MTU4LCJleHAiOjE2ODE1NDA1NTgsIm5iZiI6MTY4MTQ1NDE1OCwianRpIjoiVWNyZkZXYXR0N0dkRG54VCIsInN1YiI6IjgyNzU1IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.65akZcZt8kp4uX3etjNR6khxpXygHVzT8yeDgKwt5xQ","language":"zh_CN"}]
             */

            $response = $this->signIn($this->user)->json('GET', 'bulk-service/warehouse-commodities', $body);
            $response->assertStatus(200);
            $responseContent = $response->getContent();
            $responseArray = json_decode($responseContent, true);
            $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
            $this->assertTrue($res);
//            $response->assertDownload();
//            $expectedFileName = $warehouse->code . '-80000-大宗库存列表.csv';
//            $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFileName . '"');
//            // 应当把库存为0的产品也导出了
//            $response->assertSeeText($bulkCommodityWithoutStorage->barCode);
//            $response->assertSeeText($bulkCommodityWithoutStorage->SKU);
        }
    }
}

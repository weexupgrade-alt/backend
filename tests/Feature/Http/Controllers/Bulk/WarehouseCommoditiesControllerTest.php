<?php

namespace Tests\Feature\Http\Controllers\Bulk;

use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Bulk/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testIndex()
    {
        $warehouse = factory(Warehouse::class)->create();
        $this->hostUserLoginBefore();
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

            $response = $this->json('GET', 'bulk-service/warehouse-commodities', $body);
            $response->assertDownload();
            $expectedFileName = $warehouse->code . '-80000-大宗库存列表.csv';
            $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFileName . '"');
        }
    }
}

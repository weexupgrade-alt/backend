<?php

namespace Tests\Feature\Http\Controllers\Home;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/InventoryLogsController.php
 */
class InventoryLogsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testIndex()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'querySKU' => null,
                    'queryType' => 'in',
                    'exportExcel' => 'true',
                    'language' => 'zh_CN',
                ),
            1 =>
                array(
                    'queryDateRange' => '2023-03-01 - 2023-03-31',
                    'exportExcel' => 'true',
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/inventory-logs
             * method = HEAD
             * body = [{"querySKU":null,"queryType":"in","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgxMTExMDM4LCJleHAiOjE2ODExOTc0MzgsIm5iZiI6MTY4MTExMTAzOCwianRpIjoiZklscVh0UnR2VklXVHBNaiIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-fjHFGWjAl0LkI5uWG7zNjMwz-u6J0ARaLQQ5ZrrPs4","language":"zh_CN"},{"queryDateRange":"2023-03-01 - 2023-03-31","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgxODY2MzIzLCJleHAiOjE2ODE5NTI3MjMsIm5iZiI6MTY4MTg2NjMyMywianRpIjoiQzd3VU1oY0I5TUJBM2JTUSIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSIsImVtcGxveWVlX3Rva2VuIjpudWxsfQ.HMzcZpmp3tin56b_2LuLgxDUjlsH10HD692zZxHN4Oo","language":"zh_CN"}]
             */
            $response = $this->json('HEAD', 'home/inventory-logs', $body);
            $response->assertStatus(200);
        }
    }
}

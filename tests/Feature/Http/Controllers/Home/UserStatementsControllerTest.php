<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/UserStatementsController.php
 */
class UserStatementsControllerTest extends FeatureTestCase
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
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'warehouse_id' => '1',
                    'direction' => 'out',
                    'exportExcel' => 'true',
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/user-statements
             * method = HEAD
             * body = [{"warehouse_id":"1","direction":"out","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgyMjk4MjY4LCJleHAiOjE2ODIzODQ2NjgsIm5iZiI6MTY4MjI5ODI2OCwianRpIjoiV2k2RUdIdzFucDR0dThEOSIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSIsImVtcGxveWVlX3Rva2VuIjpudWxsfQ.kd7x2pYxY0GCsO4jnEg_EfT4WJ-xG-f2EhrDCg3uwbw","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/user-statements', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testBill()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1681638511795',
                    'perPage' => '50',
                    'page' => '1',
                    'user_id' => '82490',
                ),
            1 =>
                array(
                    'g' => '1681714540572',
                    'perPage' => '50',
                    'page' => '1',
                    'has_paid' => 'true',
                    'queryDateRange' => '2023-03-23 13:00:00 - 2023-04-17 14:00:00',
                    'user_id' => '81866',
                    'billed_started_at' => '2023-03-23 13:00:00',
                    'billed_ended_at' => '2023-04-17 14:00:00',
                ),
            2 =>
                array(
                    'g' => '1681982759328',
                    'perPage' => '50',
                    'page' => '1',
                    'queryDateRange' => '2023-01-01 13:00:00 - 2023-04-20 14:00:00',
                    'user_id' => '82775',
                    'billed_started_at' => '2023-01-01 13:00:00',
                    'billed_ended_at' => '2023-04-20 14:00:00',
                ),
            3 =>
                array(
                    'g' => '1682062079967',
                    'perPage' => '50',
                    'page' => '1',
                    'has_paid' => 'true',
                    'user_id' => '80029',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/user-statements/bills/list
             * method = GET
             * body = [{"g":"1681638511795","perPage":"50","page":"1","user_id":"82490"},{"g":"1681714540572","perPage":"50","page":"1","has_paid":"true","queryDateRange":"2023-03-23 - 2023-04-17","user_id":"81866","billed_started_at":"2023-03-23","billed_ended_at":"2023-04-17"},{"g":"1681982759328","perPage":"50","page":"1","queryDateRange":"2023-01-01 - 2023-04-20","user_id":"82775","billed_started_at":"2023-01-01","billed_ended_at":"2023-04-20"},{"g":"1682062079967","perPage":"50","page":"1","has_paid":"true","user_id":"80029"}]
             */
            $response = $this->json('GET', 'home/user-statements/bills/list', $body);
            $response->assertStatus(200);
        }
    }
}

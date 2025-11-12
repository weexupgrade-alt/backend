<?php

namespace Tests\Feature\Http\Controllers\Home;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/OnlineChargeController.php
 */
class OnlineChargeControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testIndex()
    {
        $this->hostUserLoginBefore();
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/online-charge
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/online-charge', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCreate()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'amount' => '3500',
                    'payment' => 'joinpay-union',
                    'bank' => 'ICBC_NET_B2C',
                    'language' => 'zh_CN',
                    'currency' => 'USD',
                ),
        );
        if (config('payments.joinpay.wechat.enabled', true)) {
            $bodyList[] = array(
                'amount' => '300',
                'payment' => 'joinpay-wechat',
                'language' => 'zh_CN',
                'currency' => 'USD',
            );
        }
        foreach ($bodyList as $body) {
            /**
             * url = /home/online-charge
             * method = POST
             * body = [{"amount":"300","payment":"joinpay-wechat","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzA4NjUwLCJleHAiOjE2ODAzOTUwNTAsIm5iZiI6MTY4MDMwODY1MCwianRpIjoiamJ3bzVFeTNKOHUwTHJMMiIsInN1YiI6IjgxNDc2IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.2w78HiLI-z14QRUvc_94wAvbzWQmPPj4uU3YAgv318Q","language":"zh_CN"},{"amount":"3500","payment":"joinpay-union","bank":"ICBC_NET_B2C","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwNDg5NTc4LCJleHAiOjE2ODA1NzU5NzgsIm5iZiI6MTY4MDQ4OTU3OCwianRpIjoiMFduU0hiTUVGTkhnclpTYiIsInN1YiI6IjgyNzgwIiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.zNGYvETObMdljxwhuknrPfXFs-HItCvIjAM_kZo7SUU","language":"zh_CN"}]
             */
            $response = $this->json('POST', 'home/online-charge', $body);
            $response->assertStatus(200);
        }
    }
}

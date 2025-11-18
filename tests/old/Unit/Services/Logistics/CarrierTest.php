<?php

namespace Tests\old\Unit\Services\Logistics;

use App\Services\Internal\Logistics\Carrier;
use Tests\old\TestCase;

/**
 *
 * Carrier测试
 *
 */

class CarrierTest extends TestCase
{
    /**
     * 测试PostRequest超时
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testPostRequestTimedOut()
    {
        // get timeout from env
        $timeout = env('CURL_HTTP_REQUEST_TIMEOUT');

        // set url to google.com:81
        $url = 'http://google.com:81';

        // start timer
        $time = microtime(true);

        // send request
        $result = Carrier::postRequest($url, [], '');

        // stop timer
        $time = microtime(true) - $time;

        // assert
        $this->assertEquals($result, false);
        $this->assertEquals(round($time), $timeout);
    }
}

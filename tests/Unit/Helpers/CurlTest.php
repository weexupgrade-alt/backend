<?php

namespace Tests\Unit\Helpers;

use Tests\TestCase;
use App\Helper;

/**
 *
 * Curl测试
 *
 */

class CurlTest extends TestCase
{
    /**
     * 测试curl超时时间
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testCurlTimeout()
    {
        // get timeout from env
        $timeout = env('CURL_HTTP_REQUEST_TIMEOUT');

        // set url to google.com:81
        $url = 'http://google.com:81';

        // start timer
        $time = microtime(true);

        // send request
        $result = Helper::curl($url);

        // stop timer
        $time = microtime(true) - $time;

        // assert
        $this->assertEquals($result, false);
        $this->assertEquals(round($time), $timeout);
    }
}

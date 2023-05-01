<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\ZFilesService;
use GuzzleHttp\Exception\ConnectException;

/**
 *
 * OssWatermark测试
 *
 */

class ZFilesServiceTest extends TestCase
{
    /**
     * 测试OssWatermark
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testZFilesServiceTestTimedOut()
    {
        // get timeout from env
        $timeout = env('CURL_HTTP_REQUEST_TIMEOUT');

        // set url to google.com:81
        config(['services.zfiles.server_uri_js' => 'http://google.com:81']);

        // init ZFilesService
        $ZFilesService = new ZFilesService();

        // assert
        $this->expectException(ConnectException::class);

        // start timer
        $time = microtime(true);

        // send request
        $result = $ZFilesService->batchPrintLabels([]);

        // stop timer
        $time = microtime(true) - $time;

        // assert
        $this->assertEquals($result, null);
        $this->assertEquals(round($time), $timeout);
    }
}

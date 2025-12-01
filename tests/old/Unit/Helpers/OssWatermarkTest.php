<?php

namespace Tests\old\Unit\Helpers;

use App\Helper;
use Tests\old\TestCase;

/**
 *
 * OssWatermark测试
 *
 */

class OssWatermarkTest extends TestCase
{
    /**
     * 测试OssWatermark
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testOssWatermarkFailed()
    {
        $originUrl = 'http://google.com:81/?query=1';
        $result = Helper::ossWaterMark($originUrl);
        $this->assertEquals($result, $originUrl);
    }
}

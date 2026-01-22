<?php

namespace Tests\Unit;

use App\Helper;
use Carbon\Carbon;
use Tests\TestCase;

class HelperTest extends TestCase
{
    /**
     *
     * @test
     * @group Unit/Helper
     * @return void
     */
    public function testGenerateFutureTimingSuccess()
    {
        // 已经过去的时间，直接返回
        $timeZone = 'Asia/Shanghai';
        Carbon::setTestNowAndTimezone('2080-01-01 08:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-01', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-01 00:00:00');

        // 距离生效还有一天
        // 非工作时间，不提醒
        Carbon::setTestNowAndTimezone('2079-12-31 08:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-01', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-01 00:00:00');

        // 工作时间提醒
        Carbon::setTestNowAndTimezone('2079-12-31 10:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-01', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-01 00:00:00');

        // 距离生效还有一周
        Carbon::setTestNowAndTimezone('2079-12-26 08:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-02', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-02 00:00:00');

        // 工作时间提醒
        Carbon::setTestNowAndTimezone('2079-12-26 13:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-02', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-02 00:00:00');

        // 距离生效还有一个月(30天)
        Carbon::setTestNowAndTimezone('2079-12-04 08:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-03', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-03 00:00:00');

        // 工作时间提醒
        Carbon::setTestNowAndTimezone('2079-12-04 19:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-03', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-03 00:00:00');

        // 当天第二次请求，不再进行提醒
        Carbon::setTestNowAndTimezone('2079-12-04 20:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2080-01-03', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-03 00:00:00');

        // 模拟 carbon diffInMonths 月份差计算错误的情况
        Carbon::setTestNowAndTimezone('2025-12-08 12:00:00', $timeZone);
        $futureTiming = Helper::generateFutureTiming('2026-02-01', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2026-02-01 00:00:00');
    }

    /**
     * @test
     * @group Unit/Helper/renameOssFile
     * @return void
     */
    public function testRenameOssFileWhenEmptyParams()
    {
        // 测试空的原始URL
        $result = Helper::renameOssFile('', 'new/path/file.jpg');
        $this->assertEmpty($result);

        // 测试空的新URL
        $result = Helper::renameOssFile('old/path/file.jpg', '');
        $this->assertEmpty($result);

        // 测试两个参数都为空
        $result = Helper::renameOssFile('', '');
        $this->assertEmpty($result);
    }

    /**
     * @test
     * @group Unit/Helper/renameOssFile
     * @return void
     */
    public function testRenameOssFileSuccess()
    {
        // 先上传测试文件作为原始文件
        $originUrl = Helper::uploadOss(base_path('tests/Unit/testFile.png'), 'tests/Unit/testFile.png');
        $newUrl = 'tests/Unit/testFileNew.png';

        // 执行测试
        $result = Helper::renameOssFile($originUrl, $newUrl);

        // 验证结果
        $this->assertEquals($newUrl, $result);

        // 改回原始文件名
        $result = Helper::renameOssFile($newUrl, $originUrl);
        $this->assertEquals($originUrl, $result);
    }
}

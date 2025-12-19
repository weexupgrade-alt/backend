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
}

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
        // 距离生效还有一天
        Carbon::setTestNow('2079-12-31');
        $futureTiming = Helper::generateFutureTiming('2080-01-01', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-01 00:00:00');

        // 距离生效还有一周
        Carbon::setTestNow('2079-12-26');
        $futureTiming = Helper::generateFutureTiming('2080-01-02', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-02 00:00:00');

        // 距离生效还有一个月
        Carbon::setTestNow('2079-12-02');
        $futureTiming = Helper::generateFutureTiming('2080-01-03', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-03 00:00:00');

        // 当天第二次请求，不再进行飞书通知
        Carbon::setTestNow('2080-01-03');
        $futureTiming = Helper::generateFutureTiming('2080-01-03', '旺季储位附加费收取');
        $this->assertEquals($futureTiming, '2080-01-03 00:00:00');
    }
}

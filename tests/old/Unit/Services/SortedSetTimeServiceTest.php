<?php

namespace Tests\old\Unit\Services;

use App\Services\Global\SortedSetTimeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Redis;
use Tests\old\TestCase;

class SortedSetTimeServiceTest extends TestCase
{
    /**
     * 验证是否能正常新增到有序集合中
     * @group sorted
     */
    public function testGetWithScoreAndAdd()
    {
        $cacheKey = 'sorted_set_time_testadd';
        $testVal = [1, 2, 3];
        Redis::del($cacheKey);
        $sortedService = new SortedSetTimeService($cacheKey, 300);
        $sortedService->add($testVal);
        $retList = $sortedService->getWithScore();
        $this->assertEquals(count($testVal), count($retList));
        $this->assertEquals(implode($testVal), implode(array_reverse($retList)));
    }

    /**
     * 验证清除方法是否能正常清除过的的集合
     * @group sorted
     */
    public function testDelExpire()
    {
        $cacheKey = 'sorted_set_time_testdel';
        $subSec = 100;
        Redis::del($cacheKey);
        $mockTime = Carbon::now()->subSeconds($subSec);
        Carbon::setTestNow($mockTime);
        $testVal = [1, 2, 3];
        $sortedService = new SortedSetTimeService($cacheKey, $subSec);
        $sortedService->add($testVal);
        $retList = $sortedService->getWithScore();
        $this->assertEquals(count($testVal), count($retList));
        Carbon::setTestNow(Carbon::parse(date("Y-m-d H:i:s")));
        $sortedService->delExpire();
        $retList = $sortedService->getWithScore();
        $this->assertEmpty($retList);
    }

    /**
     * 验证过期之前的集合能被清除掉
     * @group sorted
     */
    public function testAddAndDelExpire()
    {
        $cacheKey = 'sorted_set_time_testdeladd';
        $subSec = 100;
        Redis::del($cacheKey);
        $mockTime = Carbon::now()->subSeconds($subSec);
        Carbon::setTestNow($mockTime);
        $testVal = [1, 2, 3];
        $sortedService = new SortedSetTimeService($cacheKey, $subSec);
        $sortedService->add($testVal);
        $retList = $sortedService->getWithScore();
        $this->assertEquals(count($testVal), count($retList));
        Carbon::setTestNow(Carbon::parse(date("Y-m-d H:i:s")));
        $testVal = [4, 5, 6];
        $sortedService->addAndDelExpire($testVal);
        $retList = $sortedService->getWithScore();
        $this->assertEquals(count($testVal), count($retList));
        $this->assertEquals(implode($testVal), implode(array_reverse($retList)));
    }

    /**
     * 验证过期之前的集合能被清除掉
     * @group sorted
     */
    public function testgetAndDelExpire()
    {
        $cacheKey = 'sorted_set_time_testgetdel';
        $subSec = 100;
        Redis::del($cacheKey);
        $mockTime = Carbon::now()->subSeconds($subSec);
        Carbon::setTestNow($mockTime);
        $testVal = [1, 2, 3];
        $sortedService = new SortedSetTimeService($cacheKey, $subSec);
        $sortedService->add($testVal);
        $retList = $sortedService->getAndDelExpire();
        $this->assertEquals(count($testVal), count($retList));
        Carbon::setTestNow(Carbon::parse(date("Y-m-d H:i:s")));
        $testVal = [4, 5, 6];
        $sortedService->add($testVal);
        $retList = $sortedService->getAndDelExpire();
        $this->assertEquals(count($testVal), count($retList));
        $this->assertEquals(implode($testVal), implode(array_reverse($retList)));
    }
}

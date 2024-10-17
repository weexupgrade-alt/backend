<?php

namespace CommodityMerge;

use App\CommodityPlan;
use App\Services\CommodityMerge\MergeCommodity;
use Illuminate\Support\Carbon;
use Tests\Unit\UnitTestCase;
use Illuminate\Support\Facades\Queue;

class DelayCommodityMergeTest extends UnitTestCase
{
    // 测试一下延时队列
//    public function testDelayCommodityMerge()
//    {
//        // 将当前时间设置为下午 5 点
//        $desiredTime = Carbon::create(2024, 8, 1, 17, 0, 0);
//        Carbon::setTestNow($desiredTime);
//
//        // 验证当前时间是否为下午 5 点
//        $this->assertEquals('17:00', now()->format('H:i'));
//
//        $delay = now()->diffInMinutes('20:00');
//        // 模拟队列
//        Queue::fake();
//
//        $commodityPlan = factory(CommodityPlan::class)->create();
//
//        $merge = new MergeCommodity($commodityPlan->id, $commodityPlan);
//        $merge->merge();
//
//        // 验证任务是否在队列中，并且延时时间是否正确
//        Queue::assertPushed(\Illuminate\Queue\CallQueuedClosure::class, function ($job) {
//            // 比较延时后的执行时间
//            return $job->delay->diffInMinutes('20:00') == 0;
//        });
//
//        Carbon::setTestNow();
//    }
}

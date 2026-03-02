<?php

namespace Services\Business\InboundOrder\Preprocess\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Services\Business\InboundOrder\Preprocess\Logic\BindBoxTrackingService;
use Tests\UnitTestCase;

class BindBoxTrackingServiceTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function testRunSuccess(): void
    {
        // 准备数据
        $inbound = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => null,
            'tracking_at' => null,
            'created_at' => now(),
        ]);

        $box->state = InboundOrderBox::STATE_RECEIVED;
        $box->save();

        $trackingNo = 'TRACKING' . time() . rand(1000, 9999);

        \Illuminate\Support\Facades\Queue::fake();

        // 执行
        $service = new BindBoxTrackingService([
            'boxId' => $box->id,
            'inbound' => $inbound,
            'tracking_no' => $trackingNo,
        ]);
        $result = $service->handle();

        // 断言
        $this->assertTrue($result);

        // 重新从数据库获取
        $box->refresh();
        $this->assertEquals($trackingNo, $box->tracking_no);
        $this->assertNotNull($box->tracking_at);

        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendMessage::class);
    }

    public function testRunWhenTrackingRepeatThrowsException(): void
    {
        // 准备数据
        $trackingNo = 'REPEAT_TRACKING' . time();

        $inbound = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        // 已经存在半年内的跟踪号
        factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => $trackingNo,
            'created_at' => now()->subDays(10), // 半年内
        ]);

        $newBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'tracking_no' => null,
        ]);

        $newBox->state = InboundOrderBox::STATE_RECEIVED;
        $newBox->save();

        // 预期抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('warehouse-entries.bind-box-tracking.tracking-repeat'));

        // 执行
        $service = new BindBoxTrackingService([
            'boxId' => $newBox->id,
            'inbound' => $inbound,
            'tracking_no' => $trackingNo,
        ]);
        $service->handle();
    }
}

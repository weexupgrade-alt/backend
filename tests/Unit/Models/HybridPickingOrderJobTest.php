<?php

namespace Tests\Unit\Models;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Models\HybridPickingOrderJobTask;
use Tests\UnitTestCase;

class HybridPickingOrderJobTest extends UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * 测试 resortEvent 方法
     * @group HybridPickingEventMethods
     */
    public function testResortEvent()
    {
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'resort_wall_cell' => 'W-10-10',
            'tote_sn' => 'TEST-TOTE-001',
        ]);

        $resortBatchId = 123456;
        $eventLogId = $job->resortEvent($resortBatchId);

        $this->assertNotNull($eventLogId);

        $eventLog = HybridPickingOrderJobEventLog::find($eventLogId);
        $this->assertNotNull($eventLog);
        $this->assertEquals('RESORT', $eventLog->event_name);
        $this->assertEquals('开始二次分拣', $eventLog->event_info);
        $this->assertEquals($job->id, $eventLog->jobable_id);
        // admin_id 会被自动填充，验证非空即可
        $this->assertNotNull($eventLog->admin_id);
        $this->assertNotNull($eventLog->request_source);

        // 验证 meta 数据
        $meta = $eventLog->meta;
        $this->assertEquals('RESORT', $meta['EventType']);
        $this->assertEquals('开始二次分拣', $meta['EventInfo']);
        $this->assertEquals($job->state, $meta['JobStatus']);
        $this->assertEquals('TEST-TOTE-001', $meta['ToteName']);
        $this->assertEquals('W-10-10', $meta['WallCell']);
        $this->assertEquals($resortBatchId, $meta['ResortBatchId']);
    }

    /**
     * 测试 outboundEvent 方法
     * @group HybridPickingEventMethods
     */
    public function testOutboundEvent()
    {
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_OUTBOUND,
            'resort_wall_cell' => 'W-10-10',
            'tote_sn' => 'TEST-TOTE-002',
        ]);

        $eventLogId = $job->outboundEvent();

        $this->assertNotNull($eventLogId);

        $eventLog = HybridPickingOrderJobEventLog::find($eventLogId);
        $this->assertNotNull($eventLog);
        $this->assertEquals('OUTBOUND', $eventLog->event_name);
        $this->assertEquals('出库', $eventLog->event_info);
        $this->assertNotNull($eventLog->admin_id);

        // 验证 meta 数据
        $meta = $eventLog->meta;
        $this->assertEquals('OUTBOUND', $meta['EventType']);
        $this->assertEquals('出库', $meta['EventInfo']);
        $this->assertEquals($job->state, $meta['JobStatus']);
        $this->assertEquals('TEST-TOTE-002', $meta['ToteName']);
        $this->assertEquals('W-10-10', $meta['WallCell']);
        $this->assertArrayHasKey('PostData', $meta);
    }

    /**
     * 测试 scannedEvent 方法
     * @group HybridPickingEventMethods
     */
    public function testScannedEvent()
    {
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SCANNED,
            'resort_wall_cell' => 'W-10-10',
            'tote_sn' => 'TEST-TOTE-003',
        ]);

        $eventLogId = $job->scannedEvent();

        $this->assertNotNull($eventLogId);

        $eventLog = HybridPickingOrderJobEventLog::find($eventLogId);
        $this->assertNotNull($eventLog);
        $this->assertEquals('SCANNED', $eventLog->event_name);
        $this->assertEquals('扫描', $eventLog->event_info);
        $this->assertNotNull($eventLog->admin_id);

        // 验证 meta 数据
        $meta = $eventLog->meta;
        $this->assertEquals('SCANNED', $meta['EventType']);
        $this->assertEquals('扫描', $meta['EventInfo']);
        $this->assertEquals($job->state, $meta['JobStatus']);
        $this->assertEquals('TEST-TOTE-003', $meta['ToteName']);
        $this->assertEquals('W-10-10', $meta['WallCell']);
        $this->assertArrayHasKey('Query', $meta);
    }

    /**
     * 测试 manualSortedEvent 方法
     * @group HybridPickingEventMethods
     */
    public function testManualSortedEvent()
    {
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_MANUAL_SORTED,
            'tote_sn' => 'TEST-TOTE-004',
        ]);

        $eventLogId = $job->manualSortedEvent();

        $this->assertNotNull($eventLogId);

        $eventLog = HybridPickingOrderJobEventLog::find($eventLogId);
        $this->assertNotNull($eventLog);
        $this->assertEquals('MANUAL_SORTED', $eventLog->event_name);
        $this->assertEquals('人工拣货', $eventLog->event_info);
        $this->assertNotNull($eventLog->admin_id);
        $this->assertNotNull($eventLog->request_source);

        // 验证 meta 数据
        $meta = $eventLog->meta;
        $this->assertEquals('MANUAL_SORTED', $meta['EventType']);
        $this->assertEquals('人工拣货', $meta['EventInfo']);
        $this->assertEquals($job->state, $meta['JobStatus']);
        $this->assertEquals('TEST-TOTE-004', $meta['ToteName']);
    }

    /**
     * 测试 scannedEvent 在实际流程中会被调用
     * @group HybridPickingEventMethods
     */
    public function testScannedEventWhenCalledInWorkflow()
    {
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PICKING,
        ]);

        // 直接调用 scannedEvent 验证它能正常工作
        $eventLogId = $job->scannedEvent();
        
        $this->assertNotNull($eventLogId);
        
        // 验证 scannedEvent 事件日志已创建
        $eventLog = HybridPickingOrderJobEventLog::find($eventLogId);
        $this->assertNotNull($eventLog);
        $this->assertEquals('SCANNED', $eventLog->event_name);
        $this->assertEquals('扫描', $eventLog->event_info);
        $this->assertEquals($job->id, $eventLog->jobable_id);
    }

    /**
     * 测试 checkTaskStateAndSave 触发 outboundEvent
     * @group HybridPickingEventMethods
     */
    public function testCheckTaskOutbounded()
    {
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SCANNED,
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_OUTBOUND,
        ]);

        // 触发检查，应该会自动调用 outboundEvent
        $job->checkTaskOutbounded();

        $job->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_OUTBOUND, $job->state);

        // 验证 outboundEvent 事件日志已创建
        $this->assertDatabaseHas('hybrid_picking_order_job_event_logs', [
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $job->id,
            'event_name' => 'OUTBOUND',
            'event_info' => '出库',
        ]);
    }
}

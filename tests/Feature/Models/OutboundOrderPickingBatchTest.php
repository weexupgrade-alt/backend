<?php

namespace Tests\Feature\Models;

use App\OutboundOrderPickingBatch;
use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\RobotOrderJob;
use Database\Seeders\TestingSeeder;

class OutboundOrderPickingBatchTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testGetActions()
    {
        $batch = factory(OutboundOrderPickingBatch::class)->create(
            ['state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_MANUAL]
        );
        $this->assertContains('view', $batch->actions);
        $this->assertContains('view-pick-list', $batch->actions);
        $this->assertContains('cancel', $batch->actions);
        $this->assertContains('finish', $batch->actions);
        // 看不到机器人分拣
        $this->assertNotContains('sort-with-robot', $batch->actions);
        $this->assertNotContains('robot-pick-status', $batch->actions);
        // 测试pac渠道的打印标签
        $this->assertContains('print-label', $batch->actions);
        $batch->pac_ss_count = 1;
        $this->assertNotContains('print-label', $batch->actions);
        $batch->pac_ss_count = 0;
        // 测试机器人分拣
        $batch->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batch->robot_job_created = false;
        $this->assertContains('sort-with-robot', $batch->actions);
        $this->assertContains('cancel', $batch->actions);
        $this->assertNotContains('print-label', $batch->actions);
        $this->assertNotContains('finish', $batch->actions);
        // 已推送机器人作业
        $batch->robot_job_created = true;
        $this->assertContains('robot-pick-status', $batch->actions);
        $this->assertNotContains('sort-with-robot', $batch->actions);
        $this->assertNotContains('cancel', $batch->actions);
        $this->assertNotContains('finish', $batch->actions);
        // 机器人分拣已完成
        $batch->robot_completed = true;
        $this->assertContains('finish', $batch->actions);
        $this->assertNotContains('cancel', $batch->actions);
        // 批次已完成
        $batch->state = OutboundOrderPickingBatch::STATE_SORTED;
        $this->assertContains('view', $batch->actions);
        $this->assertContains('view-pick-list', $batch->actions);
        $this->assertContains('robot-pick-status', $batch->actions);
        $this->assertNotContains('cancel', $batch->actions);
        $this->assertNotContains('finish', $batch->actions);
        $this->assertNotContains('print-label', $batch->actions);
        // 人工分拣批次
        $batch->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $this->assertContains('print-label', $batch->actions);
        $this->assertNotContains('finish', $batch->actions);
        $this->assertNotContains('cancel', $batch->actions);
        $this->assertNotContains('robot-pick-status', $batch->actions);
    }
}

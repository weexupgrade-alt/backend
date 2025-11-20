<?php

namespace Tests\Feature\Models;

use App\Models\RobotOrderJob;
use App\Warehouse;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class RobotOrderJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试创建时仓库不支持机器人
     * @group Robots
     */
    public function testCreatingWithNotSupportWarehouse()
    {
        $warehouse = factory(Warehouse::class)->create();
        $this->expectExceptionMessage('该仓库不支持机器人服务');
        RobotOrderJob::create([
            'warehouse_id' => $warehouse->id,
            'admin_id' => 1,
            'tote_id' => 1,
            'job_data' => Carbon::now()
        ]);
    }

    public function testGetActions()
    {
        $defaultActions = ['view-tasks','view-logs'];
        $job = factory(RobotOrderJob::class)->create(
            ['state' => RobotOrderJob::STATE_CREATED]
        );
        $this->assertEquals($defaultActions, $job->actions);
        $job->state = RobotOrderJob::STATE_SENDING;
        $this->assertContains('resend', $job->actions);
        $job->state = RobotOrderJob::STATE_PROCESSING;
        $this->assertContains('hold', $job->actions);
        $job->state = RobotOrderJob::STATE_HOLD;
        $this->assertContains('release', $job->actions);
        $job->state = RobotOrderJob::STATE_ACCEPT;
        $this->assertEquals(true, $job->can_cancel);
        $this->assertContains('cancel', $job->actions);
        // 拣货失败
        $job->state = RobotOrderJob::STATE_FAILED;
        $this->assertEquals(true, $job->isJobPickFailed());
        $this->assertContains('finish', $job->actions);
        $this->assertContains('destory', $job->actions);
        $job->state = RobotOrderJob::STATE_DESTROYED;
        $this->assertNotContains('destory', $job->actions);
    }
}

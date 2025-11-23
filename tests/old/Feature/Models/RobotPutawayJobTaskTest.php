<?php

namespace Tests\Feature\Models;

use App\Models\RobotPutawayJobTask;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class RobotPutawayJobTaskTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试更新上架任务成功
     * @group Robots
     */
    public function testUpdatePutawayJobTaskSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $task->updateTask();
        $this->expectNotToPerformAssertions();
    }
}

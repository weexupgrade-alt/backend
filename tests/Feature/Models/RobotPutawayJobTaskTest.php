<?php

namespace Tests\Feature\Models;

use Carbon\Carbon;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use GuzzleHttp\Psr7\Request;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Exception\ConnectException;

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
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $task->updateTask();
        $this->expectNotToPerformAssertions();
    }
}

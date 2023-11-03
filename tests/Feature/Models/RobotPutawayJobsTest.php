<?php

namespace Tests\Feature\Models;

use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\RobotPutawayJobs;
use Database\Seeders\TestingSeeder;

class RobotPutawayJobsTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试创建时获取料箱编码
     * @group Robots
     */
    public function testCreatingWithNullTote()
    {
        $this->expectExceptionMessage('没有找到料箱');
        RobotPutawayJobs::create([
            'warehouse_id' => 1,
            'admin_id' => 1,
            'tote_id' => 1,
            'job_data' => Carbon::now()
        ]);
    }
}

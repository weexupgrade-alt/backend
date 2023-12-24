<?php

namespace Tests\Feature\Models;

use App\Warehouse;
use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\RobotOrderJob;
use Database\Seeders\TestingSeeder;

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
}

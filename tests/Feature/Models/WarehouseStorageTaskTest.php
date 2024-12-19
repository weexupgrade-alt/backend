<?php

namespace Tests\Feature\Models;

use App\Models\WarehouseStorageTask;
use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\RobotOrderJob;
use Database\Seeders\TestingSeeder;

class WarehouseStorageTaskTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testGetActions()
    {
        $task = factory(WarehouseStorageTask::class)->create(
            ['status' => WarehouseStorageTask::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY]
        );
        $this->assertContains('cancel', $task->actions);
        $this->assertContains('scattered-put-away', $task->actions);
        $task->source_type = WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER;
        $this->assertContains('transfer-same-area', $task->actions);
        $task->source_type = WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER;
        $this->assertContains('transfer-cross-area', $task->actions);
        $task->source_type = WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER;
        $this->assertContains('manual-restock', $task->actions);
        $task->source_type = WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER;
        $this->assertContains('outbound-restock', $task->actions);
        $task->status = WarehouseStorageTask::STATUS_FINISHED;
        $this->assertNotContains('cancel', $task->actions);
        $this->assertNotContains('scattered-put-away', $task->actions);
        $this->assertNotContains('transfer-same-area', $task->actions);
        $this->assertNotContains('transfer-cross-area', $task->actions);
        $this->assertNotContains('manual-restock', $task->actions);
        $this->assertNotContains('outbound-restock', $task->actions);
    }
}

<?php

namespace Tests\old\Unit\Models;

use App\Commodity;
use App\Models\WarehouseStorageRobotTask;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

class WarehouseStorageRobotTaskTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试获取任务时检查是否有机器人互斥任务
     * @group Robots
     */
    public function testGetTaskAndCheckIfMutaxSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $task = factory(WarehouseStorageRobotTask::class)->create([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            'commodity_id' => $commodity->id,
        ]);
        // 已有机器人与人工互斥
        $this->expectExceptionMessage("商品条码: {$commodity->barCode} 有正在进行中的机器人补货任务，不能开始人工补货");
        WarehouseStorageRobotTask::getTaskAndCheckIfMutax($commodity, WarehouseStorageRobotTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER, $task->source_id);
        $task->source_type = WarehouseStorageRobotTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER;
        $task->save();
        $this->expectExceptionMessage("商品条码: {$commodity->barCode}有正在进行中的机器人补货任务，不能开始人工补货");
        WarehouseStorageRobotTask::getTaskAndCheckIfMutax($commodity, WarehouseStorageRobotTask::SOURCE_RACK_COMMODITIES_TRANSFER, $task->source_id);

        // 已有人工与机器人互斥
        $task->source_type = WarehouseStorageRobotTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER;
        $task->save();
        $this->expectExceptionMessage("商品条码: {$commodity->barCode}有正在进行中的人工补货任务，不能开始机器人补货");
        WarehouseStorageRobotTask::getTaskAndCheckIfMutax($commodity, WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER, $task->source_id);
        $task->source_type = WarehouseStorageRobotTask::SOURCE_RACK_COMMODITIES_TRANSFER;
        $task->save();
        $this->expectExceptionMessage("商品条码: {$commodity->barCode}有正在进行中的人工补货任务，不能开始机器人补货");
        WarehouseStorageRobotTask::getTaskAndCheckIfMutax($commodity, WarehouseStorageRobotTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER, $task->source_id);
    }
/**
     * 测试机器人补货任务，已在上架中的不重复上架
     * @group Robots
     */
    public function testTryOnshelfTaskSuccess()
    {
        $task = factory(WarehouseStorageRobotTask::class)->create([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ]);
        $task->status = WarehouseStorageRobotTask::STATUS_ON_SHELF;
        $task->save();
        $task->tryOnShelf();
        $this->assertEquals(WarehouseStorageRobotTask::STATUS_ON_SHELF, $task->refresh()->status);
    }
    /**
     * 测试完成机器人补货任务，已完成的不再完成
     * @group Robots
     */
    public function testTryFinishCompletedTaskSuccess()
    {
        $task = factory(WarehouseStorageRobotTask::class)->create([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
        ]);
        $task->status = WarehouseStorageRobotTask::STATUS_FINISHED;
        $task->save();
        $task->tryFinish();
        $this->assertEquals(WarehouseStorageRobotTask::STATUS_FINISHED, $task->refresh()->status);
    }
}

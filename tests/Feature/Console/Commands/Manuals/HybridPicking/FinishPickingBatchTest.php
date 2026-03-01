<?php

namespace Tests\Feature\Console\Commands\Manuals\HybridPicking;

use App\OutboundOrderPickingBatch;
use App\Warehouse;
use Tests\FeatureTestCase;

class FinishPickingBatchTest extends FeatureTestCase
{
    /**
     * 测试成功完成混合拣货批次
     */
    public function testHandleWhenHybridPickingBatchIsCompleted()
    {
        // 准备测试数据
        $warehouse = factory(Warehouse::class)->create();

        // 创建混合拣货批次
        $batch = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => $warehouse->id,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_HYBRID,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'hybrid_completed' => true,
        ]);

        // 执行命令
        $this->artisan('manuals:hybrid-picking:finish-picking-batch')
            ->expectsOutput('开始处理未自动完成的混合批次')
            ->expectsOutput("完成混合批次，批次ID：{$batch->id}")
            ->expectsOutput('处理完成。成功：1，失败：0')
            ->assertExitCode(0);

        // 验证批次状态已更新
        $batch->refresh();
        $this->assertEquals(OutboundOrderPickingBatch::STATE_SORTED, $batch->state);
    }

    /**
     * 测试不处理未完成的混合拣货批次
     */
    public function testHandleWhenHybridPickingBatchIsIncomplete()
    {
        // 准备测试数据
        $warehouse = factory(Warehouse::class)->create();

        // 创建未完成的混合拣货批次
        $batch = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => $warehouse->id,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_HYBRID,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'hybrid_completed' => false, // 未完成
        ]);

        // 执行命令
        $this->artisan('manuals:hybrid-picking:finish-picking-batch')
            ->expectsOutput('开始处理未自动完成的混合批次')
            ->expectsOutput('处理完成。成功：0，失败：0')
            ->assertExitCode(0);

        // 验证批次状态未更新
        $batch->refresh();
        $this->assertEquals(OutboundOrderPickingBatch::STATE_SORTING, $batch->state);
    }

    /**
     * 测试不处理非混合拣货批次
     */
    public function testHandleWhenBatchIsNotHybridPicking()
    {
        // 准备测试数据
        $warehouse = factory(Warehouse::class)->create();

        // 创建人工拣货批次
        $batch = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => $warehouse->id,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
        ]);

        // 执行命令
        $this->artisan('manuals:hybrid-picking:finish-picking-batch')
            ->expectsOutput('开始处理未自动完成的混合批次')
            ->expectsOutput('处理完成。成功：0，失败：0')
            ->assertExitCode(0);

        // 验证批次状态未更新
        $batch->refresh();
        $this->assertEquals(OutboundOrderPickingBatch::STATE_SORTING, $batch->state);
    }

    /**
     * 测试批量处理多个批次
     */
    public function testHandleWhenMultipleHybridPickingBatchesExist()
    {
        // 准备测试数据
        $warehouse = factory(Warehouse::class)->create();

        // 创建多个混合拣货批次
        $batches = factory(OutboundOrderPickingBatch::class, 5)->create([
            'warehouse_id' => $warehouse->id,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_HYBRID,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'hybrid_completed' => true,
        ]);

        // 执行命令
        $exitCode = $this->artisan('manuals:hybrid-picking:finish-picking-batch')
            ->expectsOutput('开始处理未自动完成的混合批次')
            ->expectsOutput('处理完成。成功：5，失败：0')
            ->run();

        $this->assertEquals(0, $exitCode);

        // 验证所有批次状态已更新
        foreach ($batches as $batch) {
            $batch->refresh();
            $this->assertEquals(OutboundOrderPickingBatch::STATE_SORTED, $batch->state);
        }
    }

}

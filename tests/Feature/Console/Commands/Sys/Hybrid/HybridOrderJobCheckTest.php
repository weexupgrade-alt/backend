<?php

namespace Tests\Feature\Console\Commands\Sys\Hybrid;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

class HybridOrderJobCheckTest extends FeatureTestCase
{
    public function testHandlesNoWarehousesWithHybridPicking()
    {
        // 确保当前已有仓库不再标记为支持混合拣货，避免 Seeder 初始数据干扰
        Warehouse::query()->where('has_hybrid_picking', true)->update(['has_hybrid_picking' => false]);

        factory(Warehouse::class)->create(['has_hybrid_picking' => false]);

        Artisan::call('sys:hybrid:order-job-check');

        $output = Artisan::output();
        $this->assertEmpty($output);
    }


    public function testHandleWhenTriggersNotificationOnMismatch()
    {

        config(['hybrid_tote.tote_types' => ['C' => []]]);

        $warehouse = factory(Warehouse::class)->create(['has_hybrid_picking' => true]);

        factory(HybridPickingOrderJob::class, 3)->create([
            'warehouse_id' => $warehouse->id,
            'tote_type' => 'C',
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING
        ]);

        Artisan::call('sys:hybrid:order-job-check');

        $output = Artisan::output();
        // @codingStandardsIgnoreLine
        $this->assertStringContainsString("仓库 {$warehouse->code} 料箱类型:C 队列数量:0 数据库数量:3", $output);
        // @codingStandardsIgnoreLine
        $this->assertStringContainsString('任务数量不一致', $output);
    }
}

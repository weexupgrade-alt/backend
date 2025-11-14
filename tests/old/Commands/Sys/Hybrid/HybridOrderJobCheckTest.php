<?php

namespace Tests\Commands\Sys\Hybrid;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\old\TestCase;

class HybridOrderJobCheckTest extends TestCase
{
    use RefreshDatabase;

    public function testHandlesNoWarehousesWithHybridPicking()
    {
        // 确保已有仓库不被标记为支持混合拣货，避免前序用例残留的数据触发输出
        Warehouse::query()->where('has_hybrid_picking', true)->update(['has_hybrid_picking' => false]);

        factory(Warehouse::class)->create(['has_hybrid_picking' => false]);

        Artisan::call('sys:hybrid:order-job-check');

        $output = Artisan::output();
        $this->assertEmpty($output);
    }


    public function testTriggersNotificationOnMismatch()
    {

        config(['hybrid_tote.tote_types' => ['C' => []]]);

        $warehouse = factory(Warehouse::class)->create(['has_hybrid_picking' => true]);

        factory(HybridPickingOrderJob::class, 3)->create([
            'warehouse_id' => $warehouse->id,
            'tote_type' => 'C',
            'state' => HybridPickingOrderJob::STATE_CREATED
        ]);

        Artisan::call('sys:hybrid:order-job-check');

        $output = Artisan::output();
        // @codingStandardsIgnoreLine
        $this->assertStringContainsString("仓库 {$warehouse->code} 料箱类型:C 队列数量:0 数据库数量:3", $output);
        // @codingStandardsIgnoreLine
        $this->assertStringContainsString('任务数量不一致', $output);
    }
}

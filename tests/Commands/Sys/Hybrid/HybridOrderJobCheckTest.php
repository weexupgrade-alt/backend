<?php

namespace Tests\Commands\Sys\Hybrid;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use Mockery;
use App\Services\HybridPicking\OrderJobService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class HybridOrderJobCheckTest extends TestCase
{
    use RefreshDatabase;

    public function testHandlesNoWarehousesWithHybridPicking()
    {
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

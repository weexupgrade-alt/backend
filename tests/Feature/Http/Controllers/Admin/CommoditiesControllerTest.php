<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityDiscardRecord;
use Carbon\Carbon;
use Tests\FeatureTestCase;

class CommoditiesControllerTest extends FeatureTestCase
{
    /**
     * host 端弃置记录默认只能看到近三个月的数据
     */
    public function testDiscardRecordsWhenNoFilterLimited3Months()
    {
        $recent = factory(CommodityDiscardRecord::class)->create([
            'barCode' => 'SKU-RECENT-001',
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);

        $ago = factory(CommodityDiscardRecord::class)->create([
            'barCode' => 'SKU-RECENT-001',
            'warehouse_id' => 1,
            'user_id' => 80000,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.commodities.discard-records', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertDontSee((string)$ago->id);
    }

    /**
     * host 端弃置记录 SKU/条码筛选不受三个月限制
     */
    public function testDiscardRecordsWhenSkuFilterNotLimited3Months()
    {
        $barCode = 'SKU-TIMELESS-001';
        $recent = factory(CommodityDiscardRecord::class)->create([
            'barCode' => $barCode,
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);

        $ago = factory(CommodityDiscardRecord::class)->create([
            'barCode' => $barCode,
            'warehouse_id' => 1,
            'user_id' => 80000,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.commodities.discard-records', [
            'warehouseId' => 1,
            'multiSkuOrBarCode' => $barCode,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertSee((string)$ago->id);
    }

    /**
     * host 端弃置记录跟踪号筛选不受三个月限制
     */
    public function testDiscardRecordsWhenTrackingFilterNotLimited3Months()
    {
        $tracking = 'TRACK-TIMELESS-001';
        $recent = factory(CommodityDiscardRecord::class)->create([
            'tracking' => $tracking,
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);

        $ago = factory(CommodityDiscardRecord::class)->create([
            'tracking' => $tracking,
            'warehouse_id' => 1,
            'user_id' => 80000,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.commodities.discard-records', [
            'warehouseId' => 1,
            'tracking' => $tracking,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertSee((string)$ago->id);
    }

    /**
     * 校验 discardRecords 请求
     */
    public function testDiscardRecordsRequest()
    {
        // 测试参数 userId 为 1
        $response = $this->adminSignIn()->getJson(route('admin.commodities.discard-records', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->adminSignIn()->getJson(route('admin.commodities.discard-records', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');
    }


    public function testDiscardRecordsSuccess()
    {
        $today = Carbon::now()->subDays(1);
        $commodityDsicardRecord = factory(CommodityDiscardRecord::class)->create([
            'user_id' => '80000',
            'warehouse_id' => '1',
            'container' => 'rack-86;',
            'tracking' => '81224',
            'barCode' => 'test-barcode',
            'created_at' => $today->copy()->startOfDay(),
        ]);

        $today = $today->format('Y-m-d');
        $response = $this->adminSignIn()->json('GET', route('admin.commodities.discard-records'), [
            'user_id' => $commodityDsicardRecord->user_id,
            'warehouseId' => $commodityDsicardRecord->warehouse_id,
            'container' => '86',
            'tracking' => $commodityDsicardRecord->tracking,
            'multiSkuOrBarCode' => $commodityDsicardRecord->barCode,
            'queryDateRange' => "{$today} - {$today}",
        ]);
        $response->assertStatus(200);
        $response->assertSee($commodityDsicardRecord->id);
    }
}

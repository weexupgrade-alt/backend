<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use Tests\FeatureTestCase;

class WarehouseStorageTransferLogsControllerTest extends FeatureTestCase
{
    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentLog = factory(WarehouseStorageTransferLogs::class)->create([
            'warehouse_id' => 1,
            'created_at' => now()->subWeek(),
            'updated_at' => now()->subWeek(),
        ]);
        $oldLog = factory(WarehouseStorageTransferLogs::class)->create([
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-storage-transfer-logs.index', [
            'warehouseId' => 1,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn ($id) => (string)$id)
            ->all();

        $this->assertContains((string)$recentLog->id, $ids);
        $this->assertNotContains((string)$oldLog->id, $ids);
    }

    public function testIndexWhenSkuFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'barCode' => 'TRANSFER-BAR-1',
        ]);
        $oldLog = factory(WarehouseStorageTransferLogs::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'created_at' => now()->subMonths(5),
            'updated_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-storage-transfer-logs.index', [
            'warehouseId' => 1,
            'barcodeOrSku' => $commodity->barCode,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn ($id) => (string)$id)
            ->all();

        $this->assertContains((string)$oldLog->id, $ids);
    }

    public function testIndexWhenFromContainerFilterNotLimited3Months(): void
    {
        $oldLog = factory(WarehouseStorageTransferLogs::class)->create([
            'warehouse_id' => 1,
            'from_container_id' => 9999,
            'created_at' => now()->subMonths(5),
            'updated_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-storage-transfer-logs.index', [
            'warehouseId' => 1,
            'fromContainerId' => 9999,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn ($id) => (string)$id)
            ->all();

        $this->assertContains((string)$oldLog->id, $ids);
    }

    public function testIndexWhenToContainerFilterNotLimited3Months(): void
    {
        $oldLog = factory(WarehouseStorageTransferLogs::class)->create([
            'warehouse_id' => 1,
            'to_container_id' => 5555,
            'created_at' => now()->subMonths(5),
            'updated_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-storage-transfer-logs.index', [
            'warehouseId' => 1,
            'toContainerId' => 5555,
        ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn ($id) => (string)$id)
            ->all();

        $this->assertContains((string)$oldLog->id, $ids);
    }


    /**
     * 查询条件过滤
     */
    public function testIndexWhenFilter()
    {
        $commodity = factory(Commodity::class)->create();
        $log1 = factory(WarehouseStorageTransferLogs::class)->create([
            'from_container_id' => 1,
            'to_container_id' => 2,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'user_id' => 80000,
            'created_at' => now(),
            'source' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $log2 = factory(WarehouseStorageTransferLogs::class)->create([
            'from_container_id' => 3,
            'to_container_id' => 4,
            'commodity_id' => $commodity2->id,
            'warehouse_id' => 1,
            'user_id' => 80001,
            'created_at' => now()->subMonths(1),
        ]);

        $url = 'admin.warehouse-storage-transfer-logs.index';

        $response = $this->adminSignIn()->get(route($url));
        $response->assertOk();
        $this->assertCount(2, $response->json()['data']['data']);

        // 根据创建时间来查询， 查询今天的记录
        $dateRange = "{$log1->created_at->format("Y-m-d")} - {$log1->created_at->format("Y-m-d")}";
        $response = $this->adminSignIn()->get(route($url, ['queryDateRange' => $dateRange]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($log1->from_container_id, $response->json()['data']['data'][0]['from_container_id']);

        // 查询对应用户
        $response = $this->adminSignIn()->get(route($url, ['userId' => 80000]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals(80000, $response->json()['data']['data'][0]['user_id']);

        // 查询对应储位
        $response = $this->adminSignIn()->get(route($url, ['fromContainerId' => $log1->from_container_id]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($log1->from_container_id, $response->json()['data']['data'][0]['from_container_id']);

        // 查询目标储位
        $response = $this->adminSignIn()->get(route($url, ['toContainerId' => $log2->to_container_id]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($log2->to_container_id, $response->json()['data']['data'][0]['to_container_id']);

        // 根据barcode 查询
        $response = $this->adminSignIn()->get(route($url, ['barcodeOrSku' => $commodity->barCode]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($commodity->barCode, $response->json()['data']['data'][0]['commodity']['barCode']);

        // 根据SKU 查询
        $response = $this->adminSignIn()->get(route($url, ['barcodeOrSku' => $commodity2->SKU]));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals($commodity2->SKU, $response->json()['data']['data'][0]['commodity']['SKU']);

        // 根据不同source 来进行查询
        $response = $this->adminSignIn()->get(route($url, ['source' => 'transfer']));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals('库内转移', $response->json()['data']['data'][0]['source_name']);

        $response = $this->adminSignIn()->get(route($url, ['source' => 'replenish']));
        $response->assertOk();
        $this->assertCount(1, $response->json()['data']['data']);
        $this->assertEquals('储位补货', $response->json()['data']['data'][0]['source_name']);
    }
}

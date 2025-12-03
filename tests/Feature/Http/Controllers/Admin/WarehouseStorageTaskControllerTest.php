<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use Tests\FeatureTestCase;

class WarehouseStorageTaskControllerTest extends FeatureTestCase
{
    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentTask = factory(WarehouseStorageTask::class)->create([
            'created_at' => now()->subWeek(),
            'updated_at' => now()->subWeek(),
            'warehouse_id' => 1,
        ]);
        $oldTask = factory(WarehouseStorageTask::class)->create([
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.storage-task.list', [
                'warehouseId' => 1,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $this->assertContains((string) $recentTask->id, $ids);
        $this->assertNotContains((string) $oldTask->id, $ids);
    }

    public function testIndexWhenBarCodeFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'barCode' => 'STORAGE-BARCODE-1',
        ]);
        $oldTask = factory(WarehouseStorageTask::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.storage-task.list', [
                'warehouseId' => 1,
                'barCode' => $commodity->barCode,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $this->assertContains((string) $oldTask->id, $ids);
    }
}

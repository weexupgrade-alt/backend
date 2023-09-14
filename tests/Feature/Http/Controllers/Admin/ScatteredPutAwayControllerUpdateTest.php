<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScatteredPutAwayController.php
 */
class ScatteredPutAwayControllerUpdateTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'admin/scattered-put-away/%s';


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * update 提交的JSON格式
     * @param int $mountedCount
     * @return array
     */
    private function formatGetUpdateBody(int $mountedCount)
    {
        $method = 'add';
        if ($mountedCount < 0) {
            $method = 'deduce';
        }
        return [
            'change-method' => $method,
            'quantity' => abs($mountedCount),
        ];
    }

    /**
     * 验证库存增加,减少/出入库日志/正常占用储位验证
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testUpdateInventory()
    {
        $warehouseId = $this->warehouseId;
        $userId = $this->userId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $warehouseStorage = factory(WarehousesStorage::class, 10)->create([
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);
        $this->mockDispatch($warehouseStorage->toArray(), []);
        $mountedCount = 2;
        $body = $this->formatGetUpdateBody($mountedCount);
        $response = $this->adminSignIn()->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);

        //验证库存是否正常增加+2
        $newMountedCount = WarehousesStorageCommodity::where(['commodity_id' => $commodity->id])->sum('mounted_count');
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证出入库日志上架总数
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals($mountedCount, $log[0]["total_quantity"]);

        //验证有占用到储位
        $containers = WarehousesStorage::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);

        //库存扣减-1
        $deduce = -1;
        $body = $this->formatGetUpdateBody($deduce);
        $response = $this->adminSignIn()->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);

        //验证库存是否正常扣减-1
        $newMountedCount = WarehousesStorageCommodity::where(['commodity_id' => $commodity->id])->sum('mounted_count');
        $mountedCount += $deduce;
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证出入库日志上架总数
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(2, $log->count());
        Assert::assertEquals($mountedCount, $log[0]["total_quantity"]);

        //验证还是有占用到储位
        $containers = WarehousesStorage::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);

        //库存再扣减-1，当前库存=0
        $deduce = -1;
        $body = $this->formatGetUpdateBody($deduce);
        $response = $this->adminSignIn()->json('PATCH', sprintf($this->uri, $commodity->id), $body);
        $response->assertStatus(200);
        $newMountedCount = WarehousesStorageCommodity::where(['commodity_id' => $commodity->id])->sum('mounted_count');
        $mountedCount += $deduce;
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证没占用储位了
        $containers = WarehousesStorage::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->count();
        Assert::assertEquals(0, $containers);
    }
}

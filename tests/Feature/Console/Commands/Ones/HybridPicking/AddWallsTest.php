<?php

namespace Tests\Feature\Console\Commands\Ones\HybridPicking;

use App\Models\HybridPickingWall;
use App\Models\HybridPickingWallCell;
use Tests\FeatureTestCase;

class AddWallsTest extends FeatureTestCase
{
    public function testHandle()
    {
        $this->artisan('ones:hybrid-picking:add-walls', ['--warehouseIds' => '1'])
            ->expectsQuestion('请输入分拣墙数量', '2')
            ->assertExitCode(0);

        $this->assertEquals(2, HybridPickingWall::query()->where('warehouse_id', 1)->count());
        $this->assertEquals(2 * 45, HybridPickingWallCell::query()->where('warehouse_id', 1)->count());

        $this->assertDatabaseHas('hybrid_picking_walls', ['name' => 'W1', 'warehouse_id' => 1]);
        $this->assertDatabaseHas('hybrid_picking_walls', ['name' => 'W2', 'warehouse_id' => 1]);
        $this->assertDatabaseMissing('hybrid_picking_walls', ['name' => 'W3', 'warehouse_id' => 1]);

        $this->assertDatabaseHas('hybrid_picking_wall_cells', ['name' => 'W1-A-1', 'warehouse_id' => 1]);
        $this->assertDatabaseHas('hybrid_picking_wall_cells', ['name' => 'W2-E-9', 'warehouse_id' => 1]);
    }

    public function testHandleWithDefaultWarehouse()
    {
        $this->artisan('ones:hybrid-picking:add-walls')
            ->expectsQuestion('请输入分拣墙数量', '1')
            ->assertExitCode(0);

        $this->assertEquals(1, HybridPickingWall::query()->where('warehouse_id', 1)->count());
        $this->assertEquals(45, HybridPickingWallCell::query()->where('warehouse_id', 1)->count());
    }

    public function testHandleToMultipleWarehouses()
    {

        $this->artisan('ones:hybrid-picking:add-walls', ['--warehouseIds' => '1,2'])
            ->expectsQuestion('请输入分拣墙数量', '1')
            ->assertExitCode(0);

        $this->assertEquals(1, HybridPickingWall::query()->where('warehouse_id', 1)->count());
        $this->assertEquals(45, HybridPickingWallCell::query()->where('warehouse_id', 1)->count());
        $this->assertEquals(1, HybridPickingWall::query()->where('warehouse_id', 2)->count());
        $this->assertEquals(45, HybridPickingWallCell::query()->where('warehouse_id', 2)->count());
    }

    public function testHandleIfWarehouseNotExist()
    {
        $this->artisan('ones:hybrid-picking:add-walls', ['--warehouseIds' => '11'])
            ->expectsQuestion('请输入分拣墙数量', '1')
            ->assertExitCode(0);

        $this->assertEquals(0, HybridPickingWall::query()->count());
    }

}

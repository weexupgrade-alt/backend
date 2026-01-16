<?php

namespace Tests\Feature\Console\Commands\Manuals\Init;

use App\PackingMaterial;
use App\PackingMaterialStock;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitPackingMaterialStocksTest extends TestCase
{
    /**
     * @return void
     * 测试命令执行：正确初始化缺失的库存记录
     */
    public function testHandleInitializesMissingStocks(): void
    {
        // 1. 准备数据
        $warehouse1 = factory(Warehouse::class)->create();
        $warehouse2 = factory(Warehouse::class)->create();
        $material1 = factory(PackingMaterial::class)->create();
        $material2 = factory(PackingMaterial::class)->create();

        // 2. 执行命令
        $this->artisan('manuals:init-packing-material-stocks');

        // 3. 断言
        // 新增，数量 0
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material2->id,
            'warehouse_id' => $warehouse1->id,
            'quantity' => 0,
        ]);

        // 新增，数量 0
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material1->id,
            'warehouse_id' => $warehouse2->id,
            'quantity' => 0,
        ]);

        // 新增，数量 0
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material2->id,
            'warehouse_id' => $warehouse2->id,
            'quantity' => 0,
        ]);

        // 验证总数：2个仓库 * 2种包材 = 4条记录
        $count = PackingMaterialStock::whereIn('warehouse_id', [$warehouse1->id, $warehouse2->id])
            ->whereIn('packing_material_id', [$material1->id, $material2->id])
            ->count();
        $this->assertEquals(4, $count);
    }
}

<?php

namespace Tests\Unit\Services\Business\Inventory\Manager;

use App\PackingMaterial;
use App\PackingMaterialStock;
use App\Services\Business\Inventory\Manager\PackingMaterialStockManager;
use App\Warehouse;
use Tests\TestCase;

class PackingMaterialStockManagerTest extends TestCase
{

    /**
     * 测试库存自动扣减方法
     */
    public function testDecrease(): void
    {
        // 1. 准备数据
        $warehouse = factory(Warehouse::class)->create();
        $material = factory(PackingMaterial::class)->create();
        $stock = PackingMaterialStock::query()->where('packing_material_id', $material->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();
        // 2. 执行测试
        $manager = new PackingMaterialStockManager();
        $result = $manager->decrease($material->id, $warehouse->id, 5);

        // 3. 断言
        $this->assertEquals(-5, $result->quantity);
        $this->assertDatabaseHas('packing_material_stocks', [
            'id' => $stock->id,
            'quantity' => -5,
        ]);
    }
}

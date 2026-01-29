<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\PackingMaterial;
use App\PackingMaterialStock;
use App\Warehouse;
use Tests\FeatureTestCase;

class PackingMaterialStocksControllerTest extends FeatureTestCase
{
    /**
     * 测试库存列表查询接口
     */
    public function testIndex(): void
    {
        $warehouse = factory(Warehouse::class)->create();
        $material = factory(PackingMaterial::class)->create();

        // 获取当前库存
        $packingMaterialStock = PackingMaterialStock::query()->where('packing_material_id', $material->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity');

        $response = $this->adminSignIn()
            ->getJson(route('admin.packing-material-stocks.index', [
                'warehouse_id' => $warehouse->id,
                'packing_material_id' => $material->id,
            ]));

        $response->assertStatus(200)
            ->assertJsonFragment(['quantity' => $packingMaterialStock]);
    }

    /**
     * 测试增加包材库存接口
     * 测试扣减包材库存接口
     */
    public function testChange(): void
    {
        $warehouse = factory(Warehouse::class)->create();
        $material = factory(PackingMaterial::class)->create();
        $packingMaterialStock = PackingMaterialStock::query()->where('packing_material_id', $material->id)
            ->where('warehouse_id', $warehouse->id)
            ->first();
        // 增加
        $response = $this->adminSignIn()
            ->postJson(route('admin.packing-material-stocks.change'), [
                'packing_material_stocks_id' => $packingMaterialStock->id,
                'quantity' => 5,
            ]);
        $response->assertStatus(200);
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 5,
        ]);

        // 扣减
        $response = $this->adminSignIn()
            ->postJson(route('admin.packing-material-stocks.change'), [
                'packing_material_stocks_id' => $packingMaterialStock->id,
                'quantity' => -14,
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => -9
        ]);
    }
}

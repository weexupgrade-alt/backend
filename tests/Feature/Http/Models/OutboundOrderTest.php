<?php

namespace Tests\Feature\Http\Models;


use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\PackingMaterialStock;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\FeatureTestCase;

class OutboundOrderTest extends FeatureTestCase
{
    /**
     * - 测试扣减包材库存
     * - 一件代发
     * - 批量中转
     */
    public function testDeducePackingMaterialStockSuccess()
    {
        // 1. 准备基础数据
        $warehouse = factory(Warehouse::class)->create();
        $material1 = factory(PackingMaterial::class)->create();
        $material2 = factory(PackingMaterial::class)->create();

        // 清理可能自动创建的记录 (使用 forceDelete 物理删除，避免软删除记录占用唯一键)
        PackingMaterialStock::whereIn('packing_material_id', [$material1->id, $material2->id])
            ->where('warehouse_id', $warehouse->id)
            ->forceDelete();

        factory(PackingMaterialStock::class)->create([
            'packing_material_id' => $material1->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 10,
        ]);
        factory(PackingMaterialStock::class)->create([
            'packing_material_id' => $material2->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 20,
        ]);

        // 场景 A: 一件代发 (普通订单) - 按 package_id 扣减
        // ------------------------------------------------
        $normalOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $warehouse->id,
            'type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'package_id' => $material1->id,
        ]);

        // 执行扣减
        $normalOrder->deducePackingMaterialStock();

        // 验证 扣减 1 个，变为 9
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material1->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 9,
        ]);


        // 场景 B: 批量中转 (Transfer) - 按箱子扣减
        // ------------------------------------------------
        $transferOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => $warehouse->id,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);

        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $transferOrder->id,
            'packing_material_id' => $material1->id,
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $transferOrder->id,
            'packing_material_id' => $material1->id,
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $transferOrder->id,
            'packing_material_id' => $material2->id,
        ]);

        // 执行扣减
        $transferOrder->deducePackingMaterialStock();

        // 验证 再扣 2 个 (9 -> 7)
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material1->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 7,
        ]);

        // 验证 扣减 1 个 (20 -> 19)
        $this->assertDatabaseHas('packing_material_stocks', [
            'packing_material_id' => $material2->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 19,
        ]);
    }
}

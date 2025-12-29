<?php

namespace App\Services\Business\Charge\Manager;

use App\PackingMaterialStock;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 包材库存服务
 */
class PackingMaterialStockManager
{
    /**
     * host 调整库存
     * packing_material_stocks_id
     */
    public function change(int $stockId, int $quantity): PackingMaterialStock
    {
        $stock = DB::transaction(function () use ($stockId, $quantity) {
            $stock = PackingMaterialStock::query()
                ->whereKey($stockId)
                ->lockForUpdate()
                ->firstOrFail();
            $newQuantity = $stock->quantity + $quantity;
            $stock->quantity = $newQuantity;
            $stock->save();
            return $stock->refresh();
        });
        // 飞书推送库存调整
        //@codingStandardsIgnoreStart
        $operator = request()->user()->username ?? 'console';
        Feishu::sendNotifyText("
        📦 **[包材库存调整]**
        - 🏷️ **包材 ID**：`{$stock->packing_material_id}`
        - 🏬 **仓库 ID**：`{$stock->warehouse_id}`
        - 📊 **调整数量**：`" . ($quantity >= 0 ? '+' : '') . "{$quantity}`
        - 🔢 **调整后库存**：`{$stock->quantity}`
        - 👤 **操作人**：`{$operator}`
        ", Feishu::LEVEL_INFO);
        //@codingStandardsIgnoreEnd
        return $stock;
    }

    /**
     * @param int $packingMaterialId
     * @param int $warehouseId
     * @param int $quantity
     * 自动扣减库存
     */
    public function decrease(int $packingMaterialId, int $warehouseId, int $quantity)
    {
        $stock = PackingMaterialStock::query()->where('packing_material_id', $packingMaterialId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$stock) {
            // 未找到包材库存记录-创建包材的时候会创建库存记录-理论不会走到这里
            // 先创建个库存记录，数量为0
            $stock = PackingMaterialStock::create([
                'packing_material_id' => $packingMaterialId,
                'warehouse_id' => $warehouseId,
                'quantity' => 0,
            ]);
            // 飞书警告
            //@codingStandardsIgnoreStart
            Feishu::sendNotifyText("
                ⚠️ **[包材库存异常]**
                - 🏷️ **包材 ID**：`{$packingMaterialId}`
                - 🏬 **仓库 ID**：`{$warehouseId}`
                - ❗ **原因**：`未找到包材库存记录，已自动创建，数量为0，请及时检查！`
            ", Feishu::LEVEL_ERROR);
            //@codingStandardsIgnoreEnd
        }

        $stock = PackingMaterialStock::where('id', $stock->id)
            ->lockForUpdate()
            ->first();

        $stock->quantity -= $quantity;
        $stock->save();
        return $stock;
    }
}

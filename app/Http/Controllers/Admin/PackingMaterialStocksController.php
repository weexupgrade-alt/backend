<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PackingMaterialStocks\ChangeRequest;
use App\Http\Requests\Admin\PackingMaterialStocks\IndexRequest;
use App\PackingMaterialStock;
use App\Services\Business\Inventory\Manager\PackingMaterialStockManager;
use Illuminate\Http\JsonResponse;

/**
 * 包材库存管理接口（管理端）
 */
class PackingMaterialStocksController extends Controller
{
    /**
     * @param IndexRequest $request
     * @return JsonResponse
     * 查询库存列表
     */
    public function index(IndexRequest $request)
    {
        $validated = $request->validated();
        $materialId = $validated['packing_material_id'];
        $warehouseId = $validated['warehouse_id'] ?? null;
        $query = PackingMaterialStock::query()->with([
            'material:id,barcode,chinese_name,english_name',
            'warehouse:id,code,currency',
        ]);
        if ($materialId) {
            $query->where('packing_material_id', $materialId);
        }
        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }
        $perPage = $request->input('perPage', 20);
        $list = $query->orderBy('warehouse_id')->paginate((int)$perPage);
        return response()->json($list);
    }

    /**
     * @param ChangeRequest $request
     * @param PackingMaterialStockManager $manager
     * @return JsonResponse
     * 调整包材库存
     */
    public function change(ChangeRequest $request, PackingMaterialStockManager $manager): JsonResponse
    {
        $validated = $request->validated();
        $stock = $manager->change($validated['packing_material_stocks_id'], $validated['quantity']);
        return $this->response($stock);
    }
}

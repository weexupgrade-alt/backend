<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\InventoryException;
use App\InventoryLog;
use Illuminate\Http\Request;

class ScatteredPutAwayController extends BaseController
{
    public function index(Request $request)
    {
        $barCode = $request->input('barCode');
        $commit = $request->input('commit');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $flushMessage = null;
        $commodity = null;

        if ($commit) {
            $commodity = Commodity::with([
                'racks' => function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                },
                'stacks' => function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                },
                'warehouseStorage' => function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                },
            ])
                ->where('barCode', $barCode)
                ->whereHas('warehouses', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                })
                ->first();

            if (!$commodity) {
                return $this->response([], '条码对应商品不存在', 422);
            }

            $commodity = $commodity->makeVisible(['racks', 'stacks']);
        }

        return $this->response(compact(
            'flushMessage',
            'commodity',
        ));
    }

    public function update($id, Request $request)
    {
        $changeMethod = $request->input('change-method');
        $quantity = $request->input('quantity');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $commodity = Commodity::find($id);

        if (is_null($commodity)) {
            return $this->response([], '商品不存在', 400);
        }

        if ($changeMethod == 'add') {
            $commodity->addCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
        } elseif ($changeMethod == 'deduce') {
            try {
                $commodity->deduceCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
            } catch (InventoryException $e) {
                return $this->response([], $e->getMessage(), 400);
            }
        }

        return $this->response();
    }
}

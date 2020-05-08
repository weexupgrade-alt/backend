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
            $commodity = Commodity::with(['rack', 'stack'])
                ->where('barCode', $barCode)
                ->whereHas('warehouses', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                })
                ->first();

            if (!$commodity) {
                $flushMessage = [
                    'content' => '条码对应商品不存在',
                    'type' => 'danger'
                ];
            }
        }

        return view('admin.scattered-put-away.index', compact(
            'barCode',
            'flushMessage',
            'commodity',
            'warehouseId'
        ));
    }

    public function update($id, Request $request)
    {
        $changeMethod = $request->input('change-method');
        $quantity = $request->input('quantity');
        $warehouseId = $request->input('warehouseId');

        $commodity = Commodity::find($id);

        if (is_null($commodity)) {
            request()->session()->flash('message', '商品不存在');
            request()->session()->flash('alter-class', 'danger');
            return back();
        }

        if ($changeMethod == 'add') {
            $commodity->addCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
        } elseif ($changeMethod == 'deduce') {
            try {
                $commodity->deduceCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
            } catch (InventoryException $e) {
                return back()->with(['message' => $e->getMessage(), 'alert-class' => 'danger']);
            }
        }

        request()->session()->flash('message', '操作成功');
        return back();
    }
}

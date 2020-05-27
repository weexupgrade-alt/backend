<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryCheck;
use App\InventoryLog;
use App\Services\Inventory\WarehouseManager;
use Illuminate\Http\Request;
use DB;
use Auth;

class InventoryChecksController extends BaseController
{
    public function show($id)
    {
        $check = InventoryCheck::find($id);

        return $this->response(compact('check'));
    }

    public function index()
    {
        $checks = InventoryCheck::orderBy('id', 'desc')->with('adminUser')->paginate('15');

        return $this->response(compact('checks'));
    }

    public function store(Request $request)
    {
        $items = $request->json('items');
        $remark = $request->json('remark');
        $warehouseId = $request->json('warehouseId');

        DB::transaction(function () use ($items, $warehouseId, $remark) {
            $check = new InventoryCheck();
            $checkItems = [];

            foreach ($items as $item) {
                $checkItems[] = [
                    'commodity_id' => $item['id'],
                    'check_count' => $item['check_count'],
                    'remark' => $item['remark'] ?? null,
                ];
            }

            $check->items = $checkItems;
            $check->remark = $remark;
            $check->admin_user_id = Auth::guard('admin')->user()->id;
            $check->save();

            $manager = new WarehouseManager();

            foreach ($check->items as $item) {
                $commodity = Commodity::find($item['commodity_id']);
                $manager->setCount($commodity->id, $warehouseId, $item['check_count'], InventoryLog::CHANGE_METHOD_INVENTORY_CHECK);
            }
        });

        return $this->response();
    }
}

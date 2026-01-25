<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ScatteredPutAwayController\IndexRequest;
use App\Http\Requests\Admin\ScatteredPutAwayController\ShelvesRequest;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Services\Business\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\InboundOrder;
use App\InboundOrderBox;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;

class ScatteredPutAwayController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $barCode = $request->input('barCode');
        $commit = $request->input('commit');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $flushMessage = null;
        $commodity = null;

        if ($commit) {
            $commodity = Commodity::with([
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
                return $this->response([], Helper::trans('scattered-put-away.index.commodity-not-exist'), 422);
            }

            $commodity['sum_mounted_count'] = $commodity->warehouseMountedCountRealTime($warehouseId);
        }

        return $this->response(compact(
            'flushMessage',
            'commodity',
        ));
    }

    /**
     * 零星上架
     */
    public function shelves(ShelvesRequest $request)
    {
        $requestData = $request->all();
        $requestData['warehouse_id'] = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());

        $service = PutAwayService::getService('commodity', $requestData);
        $res = $service->handle();

        return $this->response($res);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityDiscardRecord;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use Illuminate\Http\Request;

class CommoditiesController extends BaseController
{
    use AdminCommoditiesController;

    protected function routeNameSpace()
    {
        return 'admin.commodities';
    }

    public function discardRecords(Request $request)
    {
        $this->validate($request, [
            'user_id' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode', null);
        $userId = $request->input('user_id', null);
        $container = $request->input('container', null);
        $tracking = $request->input('tracking', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $query = CommodityDiscardRecord::query()->where('warehouse_id', $warehouseId);

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $query->whereIn('barCode', $multiSkuOrBarCode);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($container) {
            $query->where('container', 'like', "%-$container;");
        }

        if ($tracking) {
            $query->where('tracking', $tracking);
        }
        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response($records);
    }
}

<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommodityDiscardController extends BaseController
{
    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $query = BulkCommodityDiscard::query()->where('warehouse_id', $warehouseId)->where('user_id', Auth::user()->id);

        if ($request->has('state')) {
            $query->where('state', $request->has('state'));
        }

        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response($records);

    }

    public function changeState(Request $request, $id)
    {

    }

    public function create(Request $request, $id)
    {
        /** @var BulkCommodity $commodity */
        $commodity = BulkCommodity::find($id);
        $count = $request->get('count', 0);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $warehouseMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);
        Helper::writeLog('debug', 'DISCARD start: comId='.$id.'| count='.$count.'| wId='.$warehouseId.'| warehouseMountedCount='.$warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            return $this->response([], '商品库存不足', 400);
        }
        BulkCommodityDiscard::create([
            'commodity_id' => $id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => $warehouseId,
            'count' => $count,
            'state' => BulkCommodityDiscard::STATE_DRAFT,
        ]);
        return $this->response();
    }
}

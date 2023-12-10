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
        $this->validate($request, [
            'state' => 'integer',
            'multiSkuOrBarCode' => 'string',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $query = BulkCommodityDiscard::with('commodity')->where('warehouse_id', $warehouseId)->where('user_id', Auth::user()->id);

        if ($request->has('state')) {
            $query->where('state', $request->get('state'));
        }
        if ($multiSkuOrBarCode) {
            $query->whereHas(
                'commodity',
                function ($q) use ($multiSkuOrBarCode) {
                    $querySkus = explode(',', $multiSkuOrBarCode);
                    if (count($querySkus) > 1) {
                        $q->whereIn('SKU', $querySkus)->orWhereIn('barCode', $querySkus);
                    } else {
                        $qSku = array_pop($querySkus);
                        $q->where('SKU', 'like', '%' . $qSku . '%')->orWhere('barCode', 'like', '%' . $qSku . '%');
                    }
                }
            );
        }

        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));
        foreach ($records as &$record) {
            $record['commodity']['total_mounted_count'] = $record->commodity->warehouseMountedCountRealTime($warehouseId);
        }

        return $this->response($records);
    }

    // 确认
    public function confirm(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard) || $commodityDiscard->state != BulkCommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != Auth::user()->id) {
            return $this->response([], '当前状态不能确认', 400);
        }
        $commodityDiscard->state = BulkCommodityDiscard::STATE_CONFIRM;
        $commodityDiscard->save();

        return $this->response();
    }

    // 确认前可修改弃置数量
    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'count' => 'integer|required',
            'warehouseId' => 'integer',
        ]);
        $count = $request->input('count');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard) || $commodityDiscard->state != BulkCommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != Auth::user()->id) {
            return $this->response([], '当前状态不能修改', 400);
        }
        $commodity = BulkCommodity::find($commodityDiscard->commodity_id);
        $warehouseMountedCount = $commodity->availableCount($warehouseId);
        if ($count > $warehouseMountedCount) {
            return $this->response([], '商品库存不足(只能从非转运储位,且未锁定库存中弃置)', 400);
        }
        $commodityDiscard->count = $count;
        $commodityDiscard->save();

        return $this->response();
    }

    // 创建弃置订单
    public function create(Request $request)
    {
        $this->validate($request, [
            'commodityId' => 'integer|required',
            'count' => 'integer',
        ]);
        $commodityId = $request->input('commodityId');
        /** @var BulkCommodity $commodity */
        /** @psalm-var  BulkCommodity $commodity */
        $commodity = BulkCommodity::find($commodityId);
        $count = $request->get('count', 0);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $warehouseMountedCount = $commodity->availableCount($warehouseId);
        Helper::writeLog('debug', 'DISCARD start: comId=' . $commodityId . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            return $this->response([], '商品库存不足(只能从非转运储位,且未锁定库存中弃置)', 400);
        }
        BulkCommodityDiscard::create([
            'commodity_id' => $commodityId,
            'user_id' => $commodity->user_id,
            'warehouse_id' => $warehouseId,
            'count' => $count,
            'state' => BulkCommodityDiscard::STATE_DRAFT,
        ]);
        return $this->response();
    }
}

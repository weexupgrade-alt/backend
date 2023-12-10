<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityDiscardRecord;
use App\Exceptions\InventoryException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\MessageHelper;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BulkCommodityDiscardController extends BaseController
{
    public function index(Request $request)
    {
        $this->validate($request, [
            'state' => 'integer',
            'multiSkuOrBarCode' => 'string',
            'userId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $userId = $request->input('userId', null);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $query = BulkCommodityDiscard::with('commodity')->where('warehouse_id', $warehouseId)
            ->where('state', '>=', BulkCommodityDiscard::STATE_CONFIRM);

        if ($request->has('state')) {
            $query->where('state', $request->get('state'));
        }
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $query->whereHas(
                'commodity',
                function ($q) use ($multiSkuOrBarCode) {
                    if (count($multiSkuOrBarCode) > 1) {
                        $q->whereIn('SKU', $multiSkuOrBarCode)->orWhereIn('barCode', $multiSkuOrBarCode);
                    } else {
                        $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                        $q->where('SKU', 'like', '%' . $multiSkuOrBarCode . '%')->orWhere('barCode', 'like', '%' . $multiSkuOrBarCode . '%');
                    }
                }
            );
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response($records);
    }

    // 作废
    public function cancel(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard) || $commodityDiscard->state == BulkCommodityDiscard::STATE_FINISHED) {
            return $this->response([], '当前状态不能作废', 400);
        }
        $commodityDiscard->delete();

        return $this->response();
    }

    // 完成，执行弃置操作
    public function finish(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard) || $commodityDiscard->state != BulkCommodityDiscard::STATE_CONFIRM) {
            return $this->response([], '当前订单状态无法确认完成', 400);
        }
        $count = $commodityDiscard->count;
        $warehouseId = $commodityDiscard->warehouse_id;

        $commodity = BulkCommodity::find($commodityDiscard->commodity_id);
        $warehouseMountedCount = $commodity->availableCount($warehouseId);
        Helper::writeLog('debug', 'DISCARD start: comId=' . $commodity->id . '| count=' . $count . '| wId=' . $warehouseId . '| warehouseMountedCount=' . $warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            return $this->response([], '商品库存不足(只能从非转运储位,且未锁定部分弃置)', 400);
        }
        DB::transaction(function () use ($commodity, $warehouseId, $count, $warehouseMountedCount, $id) {
            $commodity->transferCount = $count;

            try {
                $deduceCount = 0;
                if ($warehouseMountedCount > 0) {
                    $deduceCount = $count;
                    if ($deduceCount > $warehouseMountedCount) {
                        $deduceCount = $warehouseMountedCount;
                    }

                    BulkCommodity::discard($commodity->id, $warehouseId, $deduceCount, $id);
                }

                Log::error(sprintf("count: %d, deduceCount: %d, warehouseMountedCount: %d", $count, $deduceCount, $warehouseMountedCount));

                if ($count > $deduceCount) {
                    BulkCommodityDiscardRecord::create([
                        'entry_id' => BulkCommodityDiscardRecord::createEntryId($commodity->user_id),
                        'user_id' => $commodity->user_id,
                        'barCode' => $commodity->barCode,
                        'warehouse_id' => $warehouseId,
                        'container' => '',
                        'tracking' => '',
                        'number' => $count - $deduceCount,
                    ]);
                }
            } catch (InventoryException $exception) {
                return $this->response([], $exception->getMessage(), 400);
            }

            try {
                $commodity->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
                $chargeManager = $commodity->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
                $chargeManager->doCharge();
            } catch (UserStatementException $exception) {
                return $this->response([], $exception->getMessage(), 400);
            }
        });
        $commodityDiscard->state = BulkCommodityDiscard::STATE_FINISHED;
        $commodityDiscard->save();
        //清除大宗商品查询缓存
        BulkCommodity::flushQueryCache();

        MessageHelper::notifyUserDiscardRequest(\Auth::user()->id, $commodity->barCode, $count, $warehouseId);

        return $this->response();
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityDiscardRecord;
use App\Exceptions\InventoryException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\MessageHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BulkCommodityDiscardController extends BaseController
{
    public function cancel(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if ($commodityDiscard->state != BulkCommodityDiscard::STATE_CONFIRM) {
            return $this->response([], '当前状态不能作废', 400);
        }

    }

    public function discard(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if ($commodityDiscard->state != BulkCommodityDiscard::STATE_CONFIRM) {
            return $this->response([], '订单确认', 400);
        }
        $count = $commodityDiscard->count;
        $warehouseId = $commodityDiscard->warehouse_id;

        $commodity = BulkCommodity::find($commodityDiscard->commodity_id);
        $warehouseMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);
        Helper::writeLog('debug', 'DISCARD start: comId='.$commodity->id.'| count='.$count.'| wId='.$warehouseId.'| warehouseMountedCount='.$warehouseMountedCount);
        if ($count > $warehouseMountedCount) {
            return $this->response([], '商品库存不足', 400);
        }
        DB::transaction(function () use ($commodity, $warehouseId, $count, $warehouseMountedCount) {
            $commodity->transferCount = $count;

            try {
                $deduceCount = 0;
                if ($warehouseMountedCount > 0) {
                    $deduceCount = $count;
                    if ($deduceCount > $warehouseMountedCount) {
                        $deduceCount = $warehouseMountedCount;
                    }

                    BulkCommodity::discard($commodity->id, $warehouseId, $deduceCount);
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
                $chargeManager = $commodity->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
                $chargeManager->doCharge();
            } catch (UserStatementException $exception) {
                return $this->response([], $exception->getMessage(), 400);
            }
        });

        MessageHelper::notifyUserDiscardRequest(\Auth::user()->id, $commodity->barCode, $count);

        return $this->response();

    }

}

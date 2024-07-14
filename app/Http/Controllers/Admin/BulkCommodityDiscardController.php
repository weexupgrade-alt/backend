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
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardCancel;
use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardFinish;

class BulkCommodityDiscardController extends BaseController
{
    private function dealBatchQuerys(Request $request, $serviceClass)
    {
        $query = BulkCommodityDiscard::query();
        if ($request->has('ids')) {
            $ids = $request->json('ids');
            if (!is_array($ids)) {
                throw new LogicException('ids 参数格式不正确');
            }
            $query->whereIn('id', $ids);
        } else {
            $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
            $state = $request->input('state');
            if ($state != BulkCommodityDiscard::STATE_CONFIRM) {
                throw new LogicException('只有确认状态的弃置订单才能执行批量操作');
            }
            $query->where('warehouse_id', $warehouseId)->where('state', $state);
            $userId = $request->input('userId', null);
            if ($userId) {
                $query->where('user_id', $userId);
            }
        }
        $totalTargetNum = $query->count();
        if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
            throw new LogicException('当前可执行的该类订单数目为' . $totalTargetNum . '，数目过大，请缩小筛选范围。');
        }
        $targetIds = $query->pluck('id')->all();
        $service = $serviceClass::makeNew($targetIds, \Auth::user());
        $service->dispatch();
        return $service->getTotalTargetNum();
    }
    public function index(Request $request)
    {
        $this->validate($request, [
            'state' => 'integer',
            'multiSkuOrBarCode' => 'nullable|string',
            'userId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $userId = $request->input('userId', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $query = BulkCommodityDiscard::where('state', '>=', BulkCommodityDiscard::STATE_CONFIRM)
            ->where('warehouse_id', $warehouseId)
            ->with('commodity')
            ->with('backlogs');

        if ($request->has('state')) {
            if ($request->get('state') == BulkCommodityDiscard::STATE_DELETED) {
                // 只搜索已作废的弃置单
                $query->onlyTrashed();
            } else {
                $query->where('state', $request->get('state'));
            }
        } else {
            // 搜索所有状态的弃置单
            $query->withTrashed();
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
        $commodityDiscard->cancel();

        return $this->response();
    }

    /**
     * 批量作废
     */
    public function batchCancel(Request $request)
    {
        try {
            $totalTargetNum = $this->dealBatchQuerys($request, BTaskAdminBulkCommodityDiscardCancel::class);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    // 完成，执行弃置操作
    public function finish(Request $request, $id)
    {
        $commodityDiscard = BulkCommodityDiscard::find($id);
        if (empty($commodityDiscard)) {
            return $this->response([], '未找到弃置订单', 400);
        }
        try {
            $commodityDiscard->finish(\Auth::user()->id);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response();
    }

    /**
     * 批量完成
     */
    public function batchFinish(Request $request)
    {
        try {
            $totalTargetNum = $this->dealBatchQuerys($request, BTaskAdminBulkCommodityDiscardFinish::class);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }
}

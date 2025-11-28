<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Helper;
use App\CommodityDiscard;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\CommodityDiscardController\BatchCancelRequest;
use App\Http\Requests\Admin\CommodityDiscardController\BatchFinishRequest;
use App\Http\Requests\Admin\CommodityDiscardController\FinishRequest;
use App\Http\Requests\Admin\CommodityDiscardController\IndexRequest;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardCancel;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardFinish;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CommodityDiscardController extends BaseController
{
    private function dealBatchQuerys(Request $request, $serviceClass)
    {
        $query = CommodityDiscard::query();
        if ($request->has('ids')) {
            $ids = $request->json('ids');
            if (!is_array($ids)) {
                throw new LogicException(Helper::trans('commodity-discard.deal-batch-querys.invalid-ids-format'));
            }
            $query->whereIn('id', $ids);
        } else {
            $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
            $state = $request->input('state');
            if ($state != CommodityDiscard::STATE_CONFIRM) {
                throw new LogicException(Helper::trans('commodity-discard.deal-batch-querys.only-confirmed-can-batch'));
            }
            $query->where('warehouse_id', $warehouseId)->where('state', $state);
            $userId = $request->input('userId', null);
            if ($userId) {
                $query->where('user_id', $userId);
            }
        }
        $totalTargetNum = $query->count();
        if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
            throw new LogicException(Helper::trans('commodity-discard.deal-batch-querys.too-many-orders', ['count' => $totalTargetNum]));
        }
        $targetIds = $query->pluck('id')->all();
        $service = $serviceClass::makeNew($targetIds, \Auth::user());
        $service->dispatch();
        return $service->getTotalTargetNum();
    }

    public function index(IndexRequest $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $userId = $request->input('userId', null);
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $removeTime = false;
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();
        $query = CommodityDiscard::where('state', '>=', CommodityDiscard::STATE_CONFIRM)
            ->where('warehouse_id', $warehouseId)
            ->with('commodity')
            ->with('backlogs');

        if (null !== $request->input('state')) {
            if ($request->get('state') == CommodityDiscard::STATE_DELETED) {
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
            $removeTime = true; // SKU/条码精确查询，不限制时间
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

        if ($queryDateRange && !$removeTime) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('commodity-discard.index.time-range-exceeded'));
            }
        }

        if (!$removeTime) {
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }

        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response($records);
    }

    // 作废
    public function cancel(FinishRequest $request, $id)
    {
        /** @var CommodityDiscard $commodityDiscard */
        $commodityDiscard = CommodityDiscard::query()->find($id);
        if (!$commodityDiscard || $commodityDiscard->state == CommodityDiscard::STATE_FINISHED) { /** @phpstan-ignore-line */
            return $this->response([], Helper::trans('commodity-discard.cancel.state-cannot-cancel'), 400);
        }
        $commodityDiscard->cancel();

        return $this->response();
    }

    /**
     * 批量作废
     */
    public function batchCancel(BatchCancelRequest $request)
    {
        try {
            $totalTargetNum = $this->dealBatchQuerys($request, BTaskAdminCommodityDiscardCancel::class);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    // 完成，执行弃置操作
    public function finish(FinishRequest $request, $id)
    {
        /** @var CommodityDiscard $commodityDiscard */
        $commodityDiscard = CommodityDiscard::query()->find($id);
        if (!$commodityDiscard) { /** @phpstan-ignore-line */
            return $this->response([], Helper::trans('commodity-discard.finish.order-not-found'), 400);
        }

        try {
            $commodityDiscard->finish(auth()->id());
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response();
    }

    /**
     * 批量完成
     */
    public function batchFinish(BatchFinishRequest $request)
    {
        try {
            $totalTargetNum = $this->dealBatchQuerys($request, BTaskAdminCommodityDiscardFinish::class);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }
}

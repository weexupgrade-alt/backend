<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\CommodityDiscard;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\CommodityDiscardController\BatchCancelRequest;
use App\Http\Requests\Home\CommodityDiscardController\BatchConfirmRequest;
use App\Http\Requests\Home\CommodityDiscardController\IndexRequest;
use App\Services\Business\BackendTask\BTaskCommodityDiscardCancel;
use App\Services\Business\BackendTask\BTaskCommodityDiscardConfirm;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CommodityDiscardController extends BaseController
{
    private function getQueries(Request $request)
    {
        $this->validate($request, [
            'state' => 'integer|nullable',
            'multiSkuOrBarCode' => 'string|nullable',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $query = CommodityDiscard::with('commodity')->where('warehouse_id', $warehouseId)->where('user_id', auth()->id());

        if (null !== $request->input('state')) {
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
        return $query;
    }

    private function dealBatchQueries(Request $request, $serviceClass)
    {
        $query = null;
        if ($request->has('ids')) {
            $ids = $request->json('ids');
            if (!is_array($ids)) {
                throw new LogicException(Helper::trans('commodity-discard.deal-batch-queries.ids-format-invalid'));
            }
            $query = CommodityDiscard::with('commodity')->where('user_id', auth()->id())->whereIn('id', $ids);
        }
        if ($request->has('state') || $request->has('multiSkuOrBarCode')) {
            if ($request->has('state') && $request->get('state') != CommodityDiscard::STATE_DRAFT) {
                throw new LogicException(Helper::trans('commodity-discard.deal-batch-queries.only-draft-can-batch'));
            }
            $query = $this->getQueries($request);
        }
        if (!$query) {
            throw new LogicException(Helper::trans('commodity-discard.deal-batch-queries.invalid-batch-params'));
        }

        $totalTargetNum = $query->count();
        if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
            throw new LogicException(Helper::trans('commodity-discard.deal-batch-queries.target-num-too-large', ['num' => $totalTargetNum]));
        }
        $targetIds = $query->pluck('id')->all();
        $service = $serviceClass::makeNew($targetIds, \Auth::user());
        $service->dispatch();
        return $service->getTotalTargetNum();
    }

    public function index(IndexRequest $request)
    {
        $query = $this->getQueries($request);

        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $removeTimeLimit = false;
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCodes = array_filter(array_map('trim', explode(',', $multiSkuOrBarCode)));
            if (!empty($multiSkuOrBarCodes)) {
                $removeTimeLimit = true;
            }
        }

        $queryDateRange = $request->input('queryDateRange');

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('commodity-discard.index.time-range-exceeded'));
            }
        }

        // 应用默认时间过滤：只查看最近三个月的数据
        if (!$removeTimeLimit) {
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }

        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        foreach ($records as &$record) {
            $record['commodity']['total_mounted_count'] = $record->commodity->totalCountByWarehouse($warehouseId);
        }

        return $this->response($records);
    }

    // 确认
    public function confirm(Request $request, $id)
    {
        /** @var CommodityDiscard $commodityDiscard */
        $commodityDiscard = CommodityDiscard::query()->find($id);
        if (!$commodityDiscard || $commodityDiscard->state != CommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != auth()->id()) { /** @phpstan-ignore-line */
            return $this->response([], Helper::trans('commodity-discard.confirm.state-not-allowed'), 400);
        }
        $commodityDiscard->confirm();

        return $this->response();
    }

    // 确认前可修改弃置数量
    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'count' => 'integer|required|min:1',
            'warehouseId' => 'integer',
        ]);
        $count = $request->input('count');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        /** @var CommodityDiscard $commodityDiscard */
        $commodityDiscard = CommodityDiscard::query()->find($id);
        if (!$commodityDiscard || $commodityDiscard->state != CommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != auth()->id()) { /** @phpstan-ignore-line */
            return $this->response([], Helper::trans('commodity-discard.update.state-not-allowed'), 400);
        }

        /** @var Commodity $commodity */
        $commodity = Commodity::query()->find($commodityDiscard->commodity_id);
        if (!$commodity->canDeduceCount($count, $warehouseId, false)) {
            return $this->response([], Helper::trans('commodity-discard.update.inventory-not-enough'), 400);
        }
        $commodityDiscard->count = $count;
        $commodityDiscard->save();

        return $this->response();
    }

    // 创建弃置订单
    public function store(Request $request)
    {
        $this->validate($request, [
            'commodityId' => 'integer|required',
            'count' => 'integer|min:1',
        ]);
        $commodityId = $request->input('commodityId');
        /** @var Commodity $commodity */
        /** @psalm-var  Commodity $commodity */
        $commodity = Commodity::query()->find($commodityId);
        $count = $request->get('count', 0);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        Helper::writeLog('commodity-discard', 'start: comId=' . $commodityId . '| count=' . $count . '| wId=' . $warehouseId);
        if (!$commodity->canDeduceCount($count, $warehouseId, false)) {
            return $this->response([], Helper::trans('commodity-discard.store.inventory-not-enough'), 400);
        }

        CommodityDiscard::create([
            'commodity_id' => $commodityId,
            'user_id' => $commodity->user_id,
            'warehouse_id' => $warehouseId,
            'count' => $count,
            'state' => CommodityDiscard::STATE_DRAFT,
        ]);
        return $this->response();
    }

    public function cancel($id)
    {
        /** @var CommodityDiscard $commodityDiscard */
        $commodityDiscard = CommodityDiscard::query()->find($id);
        if (!$commodityDiscard || $commodityDiscard->state != CommodityDiscard::STATE_DRAFT || $commodityDiscard->user_id != auth()->id()) { /** @phpstan-ignore-line */
            return $this->response([], Helper::trans('commodity-discard.cancel.state-not-allowed'), 400);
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
            $totalTargetNum = $this->dealBatchQueries($request, BTaskCommodityDiscardCancel::class);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }

    /**
     * 批量确认
     */
    public function batchConfirm(BatchConfirmRequest $request)
    {
        try {
            $totalTargetNum = $this->dealBatchQueries($request, BTaskCommodityDiscardConfirm::class);
        } catch (LogicException $exception) {
            return $this->response([], $exception->getMessage(), 400);
        }
        return $this->response(['totalTargetNum' => $totalTargetNum]);
    }
}

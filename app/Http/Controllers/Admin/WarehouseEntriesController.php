<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\BindBoxTrackingRequest;
use App\Http\Requests\Admin\WarehouseEntries\PreprocessInboundBoxRequest;
use App\Http\Requests\Admin\WarehouseEntries\ReceivedBoxesRequest;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Http\Requests\Admin\WarehouseEntries\SpreadBatchDeleteRequest;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\MessageHelper;
use App\Models\InboundOrderStocktakeBox;
use App\Services\Business\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\TransportShelvesManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class WarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    public function spreadBatchDelete(SpreadBatchDeleteRequest $request)
    {
        $currentState = $request->input('state');
        return $this->spreadBatchCommonDeal($request, $currentState, BTaskAdminWarehouseEntriesDelete::class);
    }

    /**
     * 获取上架单储位推荐信息
     * @param ShelvesStorageInfoRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageInfo(ShelvesStorageInfoRequest $request)
    {
        $data = [
            'data' => [],
            'total' => 0,
        ];
        $stockTakeId = $request->input('stocktake_id', null);
        $count = $request->input('count', null);
        $warehouseId = $request->input('warehouse_id', null);
        $barCode = $request->input('barCode', null);
        $sourceId = $request->input('source_id', null);
        $sourceType = $request->input('source_type', null);
        // 是否批量根据清点数据来进行储位推荐
        $isBatch = $request->input('is_batch_stocktake', null);
        // 针对传递的数据判断是否可以推荐储位
        if (empty($stockTakeId)) {
            if (empty($count) || empty($warehouseId) || empty($barCode)) {
                throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.key-params-missing'));
            }
        }
        DB::transaction(function () use (&$data, $barCode, $warehouseId, $count, $sourceType, $sourceId, $stockTakeId, $isBatch) {
            if (!empty($stockTakeId)) {
                // 这里要分出来一个分支，如果是批量根据清点数据来进行储位推荐，那么这里要查出来多个清点单
                if ($isBatch) {
                    $stockTakeIds = explode(',', $stockTakeId);
                    $stockTakes = InboundOrderStocktake::query()->whereIn('id', $stockTakeIds)->get();

                    // 查询所有清点详情
                    $stockTakeItems = InboundOrderStocktakeItem::query()
                        ->whereIn('stocktake_id', $stockTakes->pluck('id')->toArray())
                        ->get();

                    // 首先看下这批过来的清点单 是否有不同仓库的
                    if ($stockTakeItems->pluck('warehouse_id')->unique()->count() > 1) {
                        throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.multi-warehouse-not-allowed'));
                    }

                    // 继续整理出来所有产品数据，将其产品数据汇总
                    $source = $stockTakes->first()->source;
                    $warehouseId = $stockTakeItems->first()->warehouse_id;
                    // 开始循环整理所有数据
                    $shelvesPreData = $stockTakeItems->groupBy('commodity_id')->map(function ($items) {
                        $first = $items->first();
                        // 获取储位推荐，要推荐的数量应该是清点数量 - 清点中已上架的数量
                        $first->count = $items->sum('count') - $items->sum('put_item_count');
                        return $first;
                    })
                    ->values();

                    foreach ($shelvesPreData as $stockTakeItem) {
                        $manager = new ShelvesManager(
                            "",
                            $stockTakeItem->commodity_id,
                            $warehouseId,
                            $stockTakeItem->count,
                            $source,
                            $stockTakeItem->commodity_id
                        );
                        $shelvesStorageInfo = $manager->shelvesStorageInfo();
                        foreach ($shelvesStorageInfo as $key => $info) {
                            $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                            $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                        }
                        $data['data'] = array_merge_recursive($data['data'], $shelvesStorageInfo);
                        $data['total'] += 1;
                    }
                } else {
                    // 走从清点单来查询推荐信息
                    /** @var InboundOrderStocktake $stockTake */
                    $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
                    if ($stockTake == null) {
                        throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.stocktake-not-found'));
                    }

                    // 修改清点单状态
                    if ($stockTake->canRunEvent('wait_put')) {
                        $stockTake->runEvent('wait_put');
                    }

                    if (!$stockTake->is_transport) {
                        //非转运推荐
                        //count=0的清点不需要推荐储位
                        $stockTakeItems = InboundOrderStocktakeItem::query()->where('stocktake_id', $stockTakeId)->where("count", ">", 0)->get();
                        if ($stockTakeItems->isEmpty()) {
                            throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.empty-stocktake-items'));
                        }

                        foreach ($stockTakeItems as $stockTakeItem) {
                            /** @psalm-suppress all */
                            $stockTakeCount = $stockTakeItem->count - $stockTakeItem->put_item_count;
                            $manager = new ShelvesManager(
                                "",
                                $stockTakeItem->commodity_id,
                                $stockTakeItem->warehouse_id,
                                $stockTakeCount,
                                $stockTake->source,
                                $stockTake->source_id
                            );
                            $shelvesStorageInfo = $manager->shelvesStorageInfo();
                            foreach ($shelvesStorageInfo as $key => $info) {
                                $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                                $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                            }
                            $data['data'] = array_merge_recursive($data['data'], $shelvesStorageInfo);
                            $data['total'] += 1;
                        }
                    } else {
                        //转运推荐：未放满的已占据储位（最多20个储位）+ 1个新的未占据储位（只能是密集区和卡板区）
                        $entry = $this->findResourceById($stockTake->source_id);
                        if (!$entry) {
                            throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.inbound-order-not-found'));
                        }
                        //转运箱子详情表
                        $stockTakeBoxs = InboundOrderStocktakeBox::query()->with(['box' => function ($query) {
                            $query->select('id', 'boxId', 'state');
                        }])->where('stocktake_id', $stockTakeId)->select(['box_id', 'id', 'stocktake_id'])->get();
                        if ($stockTakeBoxs->isEmpty()) {
                            throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.empty-stocktake-boxes'));
                        }

                        $manager = new TransportShelvesManager(0, $entry->warehouse_id, $stockTakeBoxs->count(), $stockTake->source, $stockTake->source_id, $entry->user_id, $stockTake->is_transport);
                        $shelvesStorageInfo = $manager->shelvesStorageInfo();
                        $data['data'] += $shelvesStorageInfo;
                        $data['stock_take_boxes'] = $stockTakeBoxs;
                        $data['total'] += 1;
                    }
                }
            } else {
                // 走单个商品推荐
                /** @var Commodity $commodity */
                $commodity = Commodity::query()->where('barCode', $barCode)->first();
                $manager = new ShelvesManager("", $commodity->id, $warehouseId, $count, $sourceType, $sourceId);
                $shelvesStorageInfo = $manager->shelvesStorageInfo();
                $data['data'] += $shelvesStorageInfo;
                $data['total'] += 1;
            }
        });
        $data['total'] = count($data['data']);
        // 在返回之前，查看本次推荐的储位当中是否有缓存的储位，现阶段是一个总览的显示，不用每个储位的缓存时间都拉出来，
        $cacheStorageTime = collect($data['data'])->max('cacheStorageTime');
        $data['cacheStorageTime'] = $cacheStorageTime;
        return $this->response(compact('data'));
    }

    /**
     * 头程箱子预处理接口
     * @param PreprocessInboundBoxRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function preprocessInboundBox(PreprocessInboundBoxRequest $request)
    {
        /** @var InboundOrderBox $box */
        $box = $request->input('box');
        // 处理箱子状态
        if ($box->canRunEvent('receive')) {
            $box->runEvent('receive');
        }
        return $this->response($box);
    }

    public function bindBoxTracking(BindBoxTrackingRequest $request)
    {
        // 进行tracking 的绑定， 以及给客户发送站内信
        /** @var InboundOrderBox $box */
        $box = $request->input('box');
        /** @var InboundOrder $inbound */
        $inbound = $request->input('inbound');
        $trackingNo = $request->input('tracking_no');

        // tracking 在半年内不能重复绑定
        $existe = InboundOrderBox::query()
            ->where('created_at', '>=', now()->subDays(180))
            ->where('tracking_no', $trackingNo)
            ->exists();
        if ($existe) {
            throw new LogicException(
                Helper::trans('warehouse-entries.bind-box-tracking.tracking-repeat')
            );
        }

        $box->tracking_no = $trackingNo;
        $box->tracking_at = now();
        $box->save();

        // 发送站内信
        MessageHelper::bindingBoxTrackingSuccess(
            $inbound->user_id,
            $inbound->entryId,
            $box->boxId,
            $trackingNo,
            $inbound->warehouse_id
        );

        return $this->response();
    }

    /**
     * 查看近期已签收箱子列表
     */
    public function receivedBoxes(ReceivedBoxesRequest $request)
    {
        $entryId = $request->input('entryId', null);
        $trackingNo = $request->input('trackingNo', null);
        $queryDateRange = $request->input('queryDateRange', null);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $userId = $request->input('userId', null);

        $removeTime = false;
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $query = InboundOrderBox::query()
            ->whereNotNull('tracking_no')
            ->with(['entry'])
            ->whereHas('entry', function ($query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            })
            ->when($userId, function ($query) use ($userId) {
                $query->whereHas('entry', function ($query2) use ($userId) {
                    $query2->where('user_id', $userId);
                });
            })
            ->orderBy('tracking_at', 'desc');

        if ($entryId) {
            $removeTime = true;
            $query->whereHas('entry', function ($query2) use ($entryId) {
                $query2->where('entryId', $entryId);
            });
        }

        if ($trackingNo) {
            $removeTime = true;
            $query->where('tracking_no', $trackingNo);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('warehouse-entries.index.time-range-exceeded'));
            }
        }

        if (!$removeTime) {
            $query->whereBetween('tracking_at', [$fromDate, $toDate]);
        }
        /** @psalm-suppress InvalidArgument */
        $data = $query->paginate(request('perPage', 20));
        return $this->response($data);
    }
}

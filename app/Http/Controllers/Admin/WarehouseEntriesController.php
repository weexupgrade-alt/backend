<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Http\Requests\Admin\WarehouseEntries\BindBoxTrackingRequest;
use App\Http\Requests\Admin\WarehouseEntries\PreprocessInboundBoxRequest;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageInfoRequest;
use App\Http\Requests\Admin\WarehouseEntries\ShelvesStorageLargeVolumeInfoRequest;
use App\Http\Requests\Admin\WarehouseEntries\SpreadBatchDeleteRequest;
use App\Http\Requests\Admin\WarehouseEntries\UploadFileCompleteStockTakeRequest;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\MessageHelper;
use App\Models\InboundOrderStocktakeBox;
use App\Services\Business\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\TransportShelvesManager;
use App\Services\ExcelWriter\UploadFileCompleteStockTakeImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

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
                        $first->count = $items->sum('count');
                        return $first;
                    })
                    ->values();

                    foreach ($shelvesPreData as $stockTakeItem) {
                        $manager = new ShelvesManager("", $stockTakeItem->commodity_id, $warehouseId, $stockTakeItem->count, $source, $stockTakeItem->commodity_id);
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
                            $manager = new ShelvesManager("", $stockTakeItem->commodity_id, $stockTakeItem->warehouse_id, $stockTakeItem->count, $stockTake->source, $stockTake->source_id);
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
     * 获取超大体积上架单储位推荐信息
     * 这是个简易版的推荐储位上架，仅针对超大体积商品，可以去掉多余的通用逻辑
     * @param ShelvesStorageLargeVolumeInfoRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function shelvesStorageLargeVolumeInfo(ShelvesStorageLargeVolumeInfoRequest $request)
    {
        $data = [
            'data' => [],
            'total' => 0,
        ];
        $stockTakeId = $request->input('stocktake_id', null);
        // 针对传递的数据判断是否可以推荐储位
        if (empty($stockTakeId)) {
            throw new LogicException(Helper::trans('warehouse-entries.shelves-storage-info.key-params-missing'));
        }
        DB::transaction(function () use (
            &$data,
            $stockTakeId
        ) {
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
                $stockTakeItems = InboundOrderStocktakeItem::query()
                    ->where('stocktake_id', $stockTakeId)
                    ->where("count", ">", 0)
                    ->get();
                if ($stockTakeItems->isEmpty()) {
                    throw new LogicException(
                        Helper::trans('warehouse-entries.shelves-storage-info.empty-stocktake-items')
                    );
                }

                /** @var InboundOrderStocktakeItem $stockTakeItem */
                foreach ($stockTakeItems as $stockTakeItem) {
                    $manager = new ShelvesManager(
                        "",
                        /** @psalm-suppress UndefinedMagicPropertyFetch */
                        $stockTakeItem->commodity_id,
                        /** @psalm-suppress UndefinedMagicPropertyFetch */
                        $stockTakeItem->warehouse_id,
                        /** @psalm-suppress UndefinedMagicPropertyFetch */
                        $stockTakeItem->count,
                        $stockTake->source,
                        $stockTake->source_id,
                        false,
                        true // 超大件产品储位推荐
                    );
                    $shelvesStorageInfo = $manager->shelvesStorageInfo();
                    foreach ($shelvesStorageInfo as $key => $info) {
                        $shelvesStorageInfo[$key]['stock_count'] = $stockTakeItem->count;
                        /** @psalm-suppress all */
                        $shelvesStorageInfo[$key]['stocktake_item_id'] = $stockTakeItem->id;
                    }
                    $data['data'] = array_merge_recursive($data['data'], $shelvesStorageInfo);
                    $data['total'] += 1;
                }
            } else {
                //转运推荐：未放满的已占据储位（最多20个储位）+ 1个新的未占据储位（只能是密集区和卡板区）
                $entry = $this->findResourceById($stockTake->source_id);
                if (!$entry) {
                    throw new LogicException(
                        Helper::trans('warehouse-entries.shelves-storage-info.inbound-order-not-found')
                    );
                }
                //转运箱子详情表
                $stockTakeBoxs = InboundOrderStocktakeBox::query()->with(['box' => function ($query) {
                    $query->select('id', 'boxId', 'state');
                }])->where('stocktake_id', $stockTakeId)->select(['box_id', 'id', 'stocktake_id'])->get();
                if ($stockTakeBoxs->isEmpty()) {
                    throw new LogicException(
                        Helper::trans('warehouse-entries.shelves-storage-info.empty-stocktake-boxes')
                    );
                }

                $manager = new TransportShelvesManager(
                    0,
                    $entry->warehouse_id,
                    $stockTakeBoxs->count(),
                    $stockTake->source,
                    $stockTake->source_id,
                    $entry->user_id,
                    $stockTake->is_transport,
                    true, // 超大件产品储位推荐
                );
                $shelvesStorageInfo = $manager->shelvesStorageInfo();
                $data['data'] += $shelvesStorageInfo;
                $data['stock_take_boxes'] = $stockTakeBoxs;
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
     * 上传文件自动完成头程单清点
     */
    public function uploadFileCompleteStockTake(UploadFileCompleteStockTakeRequest $request)
    {
        // 读取上传文件的数据
        $import = new UploadFileCompleteStockTakeImport();
        Excel::import($import, $request->file('file'));

        $warehouseId = Commodity::currentWarehouse();

        $entryId = $import->entryId;
        // 拿取头程单
        $inbound = InboundOrder::query()
            ->where('entryId', $entryId)
            ->with(['boxes.items'])
            ->first();
        if (empty($inbound)) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.inbound-not-found')
            );
        }
        // 查看入库单的仓库是否和当前操作管理员的仓库一致
        if ($warehouseId != $inbound->warehouse_id) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.warehouse-not-match')
            );
        }
        if ($inbound->container_standard == InboundOrder::TYPE_FULL) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.full-container-not-support')
            );
        }
        if ($inbound->state == InboundOrder::STATE_DRAFT) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.draft-not-support')
            );
        }
        // 开始整理清点数据来完成清点
        $items = $import->parsedData;
        // 把涉及到的产品都查询出来
        $Skus = collect($items)->pluck('sku')->unique()->toArray();
        $commodityList = Commodity::query()
            ->whereIn('SKU', $Skus)
            ->get()
            ->keyBy('SKU');

        // 这里需要循环一遍头程箱子表，拿出来每个产品对应的箱子id
        foreach ($items as $key => $item) {
            $items[$key]['box_id'] = [];
            $commodityId = $commodityList[$item['sku']]->id;
            $items[$key]['id'] = $commodityId;
            $items[$key]['unqualified_count'] = 0;
            // 这里去循环头程箱子物品表
            foreach ($inbound->boxes as $box) {
                foreach ($box->items as $boxItem) {
                    if ($boxItem->commodity_id == $commodityId) {
                        // 将对应的箱子写入到数据中
                        $items[$key]['box_id'] = array_merge(
                            $items[$key]['box_id'],
                            [$box->boxId]
                        );
                        $items[$key]['box_id'] = array_unique($items[$key]['box_id']);
                    }
                }
            }
            $items[$key]['box_id'] = $items[$key]['box_id'] ? implode(',', $items[$key]['box_id']) : [];
        }
        $sourceId = $inbound->id;
        $sourceType = InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES;

        try {
            /** @var StockTakeManager $managerClass */
            $managerClass = InboundOrderStocktake::getStockTakeManager($sourceType);
            $manager = new $managerClass(
                $items,
                $sourceType,
                $sourceId,
            );
            $manager->stockTake();
        } catch (\Throwable $e) {
            Helper::writeLog('stock-take-manager-err-log', [
                'message' => $e->getMessage(),
                'info' => $e->getTraceAsString()
            ]);
            throw $e;
        }
        return $this->response($entryId);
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
}

<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\WarehousesStorage\ContainerRequest;
use App\Http\Requests\Admin\WarehousesStorage\DeleteStockTakeRequest;
use App\Http\Requests\Admin\WarehousesStorage\GetCommodityBatchRequest;
use App\Http\Requests\Admin\WarehousesStorage\GetStockBarcodeRecommendRequest;
use App\Http\Requests\Admin\WarehousesStorage\GetStockTakeRequest;
use App\Http\Requests\Admin\WarehousesStorage\SetStorageAllowTypeRequest;
use App\Http\Requests\Admin\WarehousesStorage\StockTakePrintRequest;
use App\Http\Requests\Admin\WarehousesStorage\StockTakeRequest;
use App\Http\Requests\Admin\WarehousesStorage\StorageAllowTypeListRequest;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InventoryLog;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Business\Inventory\StockTakeManager\StockTakeManager;
use App\Services\Business\Inventory\StockTakeManager\WarehouseEntriesStockTakeManager;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Http\JsonResponse;

class WarehouseStorageController extends BaseController
{
    /**
     * 根据储位id，仓库id，储位区域获取储位信息
     * @param ContainerRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function container(ContainerRequest $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $containerId = $request->input('container_id', null);
        $storageArea = $request->input('storage_area', null);

        $storageManager = new StorageManager();
        $container = $storageManager->getStorageInfo($containerId, $storageArea, $warehouseId);
        if (empty($container)) {
            return $this->response([], Helper::trans('warehouse-storage.container.storage-not-found'), 400);
        }
        return $this->response($container);
    }

    public function getStockBarcodeRecommend(GetStockBarcodeRecommendRequest $request)
    {
        $warehouseId = $request->input('warehouseId');
        $entryId = $request->input('entryId');
        /** @var Commodity $commodity */
        $commodity = $request->input('commodity');

        // 拿取头程单信息
        $inboundOrder = InboundOrder::query()
            ->where('entryId', $entryId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (empty($inboundOrder)) {
            throw new LogicException(
                Helper::trans('warehouse-storage.get-stock-barcode-recommend.entry-not-found', [
                    'entryId' => $entryId
                ])
            );
        }

        // 拿取此头程内所有的清点单和清点详请
        $stocktake = InboundOrderStocktake::query()
            ->whereIn('source', [
                InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
                InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
            ])
            ->where('source_id', $inboundOrder->id)
            ->where('status', '<>', InboundOrderStocktake::STATUS_FINISHED)
            ->get();

        // 此数值为此头程清点单内，此商品已清点还未上架的数量。
        $commodityCount = 0;
        // 接下来去循环所有的清点详情，找到对应的产品数据
        $stocktake->each(function ($item) use ($commodity, &$commodityCount) {
            $item->items->each(function ($item) use ($commodity, &$commodityCount) {
                if ($item->commodity_id == $commodity->id) {
                    $commodityCount += $item->count - $item->put_item_count;
                }
            });
        });

        // 针对需要上架的产品数量进行储位推荐
        $data = [
            'data' => [],
        ];
        // 走单个商品推荐
        $manager = new ShelvesManager(
            "",
            $commodity->id,
            $warehouseId,
            $commodityCount,
            ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            $inboundOrder->id
        );

        $shelvesStorageInfo = $manager->shelvesStorageInfo();
        $data['data'] += $shelvesStorageInfo;
        $data['total'] = count($data['data']);
        // 在返回之前，查看本次推荐的储位当中是否有缓存的储位，现阶段是一个总览的显示，不用每个储位的缓存时间都拉出来，
        $cacheStorageTime = collect($data['data'])->max('cacheStorageTime');
        $data['cacheStorageTime'] = $cacheStorageTime;
        $data['commodityCount'] = $commodityCount;
        $data['nowQueryTime'] = time();
        return $this->response(compact('data'));
    }

    public function stockTake(StockTakeRequest $request)
    {
        $commodities = $request->input('commodities', null);
        $boxes = $request->input('boxes', null);
        $sourceId = $request->input('source_id', null);
        $sourceType = $request->input('source_type', null);
        $containerStandard = $request->input('container_standard', null);
        $hasLiveUnloadingCharge = $request->input('has_live_unloading_charge', null);
        $tracking = $request->input('tracking', null);
        $loadType = $request->input('loadType', null); // 整柜装载类型
        // 机器人清点任务部分在机器人上架中处理，此处为人工（非机器人）清点部分
        $isRobotJob = false;
        // 参数越来越多，以后针对于个别的清点类型需要的参数，放到$params里面来进行传递
        $params = [
            'is_truck' => $request->input('is_truck', null),
            'is_inbound_first' => $request->input('is_inbound_first', null),
        ];

        try {
            /** @var StockTakeManager $managerClass */
            $managerClass = InboundOrderStocktake::getStockTakeManager($sourceType);
            /** @var WarehouseEntriesStockTakeManager $manager */
            $manager = new $managerClass($commodities, $sourceType, $sourceId, $containerStandard, $hasLiveUnloadingCharge, $isRobotJob, $boxes, $tracking, $params, $loadType);
            $res = $manager->stockTake();
        } catch (\LogicException $e) {
            Helper::writeLog('stock-take-manager-err-log', [
                'message' => $e->getMessage(),
                'info' => $e->getTraceAsString()
            ]);
            return $this->response([], $e->getMessage(), 400);
        } catch (\Throwable $e) {
            Helper::writeLog('stock-take-manager-err-log', [
                'message' => $e->getMessage(),
                'info' => $e->getTraceAsString()
            ]);
            throw $e;
//            return $this->response([], $e->getMessage(), 422);
        }
        return $this->response($res);
    }

    public function getStockTake(GetStockTakeRequest $request)
    {
        $sourceType = $request->input('source_type', null);
        $sourceId = $request->input('source_id', null);
        $tracking = $request->input('tracking', null);

        if (!empty($tracking)) {
            // tracking 支持多选
            $trackingList = explode(',', $tracking);
            $box = ReturnPlanEntryBox::query()->whereIn('trackingNumber', $trackingList)->get();
            if ($box->count() > 0) {
                $sourceId = implode(',', $box->pluck('entry_id')->unique()->toArray());
            } else {
                // tracking 查询比较特殊，独立于 sourceId 的查询，这里如果查询不到箱子，则返回一个空数据，表明没有清点数据
                return $this->response();
            }
        }

        //source = entries 的，是需要包含 entries ， bulk_entries_transport 和bulk_entries_non_transport 这三种都能查出来
        if (in_array($sourceType, InboundOrderStocktake::getEntrySourceList())) {
            $whereInSource = InboundOrderStocktake::getEntrySourceList();
        } else {
            $whereInSource = [
                $sourceType
            ];
        }
        $query = InboundOrderStocktake::query()
            ->whereIn('source', $whereInSource)
            ->when($sourceId, function ($query) use ($sourceId) {
                $sourceIds = explode(',', $sourceId);
                $query->whereIn('source_id', $sourceIds);
            })
//            ->when($tracking, function ($query) use ($tracking) {
//                $box = ReturnPlanEntryBox::where('trackingNumber', $tracking)->first();
//                if (empty($box)) {
//                    return null;
//                }
//                $query->where('source_id', $box->entry_id);
//            })
            ->where('is_robot_job', false);

        $orderId = $request->input('order_id', null);
        // 如果现在是头程清点，并且orderId 不为空，那么进行一个查询
        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES && !empty($orderId)) {
            // 分割一下orderId
            $exps = explode('.', $orderId);
            if (count($exps) == 2) {
                $boxId = $exps[1];
                // 做一个 has的属性筛选
                $query->whereHas('items', function ($query) use ($boxId) {
                    $query->where('box_id', $boxId);
                });
            }
        }

        $with = [
            'items.commodity',
            'boxes.box.items.commodity',
            'items.bulkCommodity',
        ];

        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN) {
            $with[] = 'items.returnBox';
        }

        $results = $query->orderBy('status', 'desc')
            ->with($with)->get();

        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN) {
            $results = $results->map(function ($result) {
                // 假设 items 是一个集合，并且你只需要第一个 item 的 returnBox 的 trackingNumber
                if ($result->items->isNotEmpty()) {
                    $firstItem = $result->items->first();
                    if ($firstItem->returnBox) {
                        $result->trackingNumber = $firstItem->returnBox->trackingNumber;
                    }
                }
                return $result;
            });
        }
        return $this->response($results);
    }

    /**
     * 修改清点单状态
     * @param StockTakePrintRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function stockTakePrint(StockTakePrintRequest $request)
    {
        $stockTakeId = $request->input('stocktake_id');

        /** @var InboundOrderStocktake $stockTake */
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        if ($stockTake == null) {
            throw new LogicException(Helper::trans('warehouse-storage.stock-take-print.not-found'));
        }

        $stockTake->runEvent('print');
        return $this->response();
    }

    /**
     * 删除清点单
     */
    public function deleteStockTake($id, DeleteStockTakeRequest $request)
    {
        /** @var InboundOrderStocktake $stockTake */
        $stockTake = InboundOrderStocktake::query()->findOrFail($id);
        if (!in_array($stockTake->status, InboundOrderStocktake::canDeleteState())) {
            throw new LogicException(Helper::trans('warehouse-storage.delete-stock-take.cannot-delete'));
        }
        $stockTake->delete();
        return $this->response([], Helper::trans('warehouse-storage.delete-stock-take.deleted'));
    }

    /**
     * 获取产品剩余的储位批次
     */
    public function getCommodityBatch(GetCommodityBatchRequest $request)
    {
        $warehouseId = $request->input('warehouse_id', Commodity::currentWarehouse());

        /** @var Commodity $commodity */
        $commodity = $request->input('commodity');

        // 根据产品和 仓库去查找对应的批次。
        $batchs = WarehouseStorageBoxCommodity::query()
            ->where('mounted_count', '>', 0)
            ->where('commodity_id', $commodity->id)
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('put_on_at')
            ->get()
            ->toArray();

        // 这里拿到批次信息之后要进行一些信息的拼接
        foreach ($batchs as $key => $batch) {
            $sourceName = $batch['source'];
            $sourceOrderId = Helper::trans('warehouse-storage.source.unknown');
            switch ($batch['source']) {
                case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                    $sourceName = Helper::trans('inventory-log.human-change-method.scattered-put-away');
                    break;
                case InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY:
                case WarehouseStorage::SOURCE_WAREHOUSE_ENTRY:
                    $sourceName = Helper::trans('inventory-log.human-change-method.warehouse-entry');
                    // 查询入库单
                    /** @var InboundOrder  $order */
                    $order = InboundOrder::query()->withTrashed()->find($batch['source_id']);
                    if ($order) { /** @phpstan-ignore-line */
                        $sourceOrderId = $order->entryId;
                    }
                    break;
                case InventoryLog::CHANGE_METHOD_RETURN_ORDER:
                    $sourceName = Helper::trans('inventory-log.human-change-method.return-order');
                    /** @var ReturnOrder $order */
                    $order = ReturnOrder::query()->withTrashed()->find($batch['source_id']);
                    if ($order) { /** @phpstan-ignore-line */
                        $sourceOrderId = $order->orderId;
                    }
                    break;
                case InventoryLog::CHANGE_METHOD_RETURN_CLAIM:
                    $sourceName = Helper::trans('inventory-log.human-change-method.return-claim');
                    break;
                case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                    $sourceName = Helper::trans('inventory-log.human-change-method.to-common-commodity');
                    break;
                case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                    $sourceName = Helper::trans('inventory-log.human-change-method.to-bulk-commodity');
                    break;
                case InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD:
                case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                    $sourceName = Helper::trans('inventory-log.human-change-method.commodity-discard');
                    break;
                case WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY:
                    $sourceName = Helper::trans('warehouse-storage.source.return-plan-entry');
                    /** @var ReturnPlanEntry $order */
                    $order = ReturnPlanEntry::query()->withTrashed()->find($batch['source_id']);
                    if ($order) { /** @phpstan-ignore-line */
                        $sourceOrderId = $order->entryId;
                    }
                    break;
                case WarehouseStorage::SOURCE_FROM_COMMODITY:
                    $sourceName = Helper::trans('warehouse-storage.source.from-commodity');
                    break;
                default:
                    $sourceName = $batch['source'];
                    $sourceOrderId = Helper::trans('warehouse-storage.source.unknown');
            }

            $batchs[$key]['sourceName'] = $sourceName;
            $batchs[$key]['sourceOrderId'] = $sourceOrderId;
            $batchs[$key]['container'] = WarehouseStorage::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'container_id' => $batch['container_id'],
                    'storage_area' => $batch['storage_area']
                ])
                ->first();
        }

        return $this->response($batchs);
    }

    public function storageAllowTypeList(StorageAllowTypeListRequest $request)
    {
        /** @psalm-suppress all */
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $storageArea = $request->input('storage_area', null);
        $layer = $request->input('layer', null);
        $containerId = $request->input('container_id', null);
        $allowType = $request->input('allow_type', null);
        $userId = $request->input('user_id', null);

        $query = WarehouseStorage::query()
            ->where('warehouse_id', $warehouseId)
            ->when($storageArea, function ($query) use ($storageArea) {
                $query->where('storage_area', $storageArea);
            })
            ->when($layer, function ($query) use ($layer) {
                $query->where('layer', $layer);
            })
            ->when($containerId, function ($query) use ($containerId) {
                $query->where('container_id', $containerId);
            })
            ->when($userId, function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->when($allowType, function ($query) use ($allowType) {
                $query->where('allow_type', $allowType);
            })
            ->orderByRaw('CAST(container_id as BIGINT) asc');

        /** @psalm-suppress all */
        $pagination = $query->paginate(request('perPage', 20));

        return $this->response($pagination);
    }

    public function setStorageAllowType(SetStorageAllowTypeRequest $request)
    {
        /** @var WarehouseStorage $storage */
        $storage = $request->input('storage');
        $storage->allow_type = $request->input('allow_type');
        $storage->save();

        return $this->response();
    }
}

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
use App\Services\Business\InboundOrder\ShelvesStorage\ShelvesStorageService;
use App\Services\Business\InboundOrder\StockTake\StockTakeService;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Business\ReturnPlan\QueryStockTake\QueryStockTakeService;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Http\JsonResponse;
use Throwable;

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

    /**
     * @throws LogicException
     */
    public function getStockBarcodeRecommend(GetStockBarcodeRecommendRequest $request)
    {
        $requestData = $request->all();
        $service = ShelvesStorageService::getService('inbound_order_remaining_commodity', $requestData);
        $data = $service->handle();

        return $this->response(compact('data'));
    }

    /**
     * @throws LogicException
     * @throws Throwable
     */
    public function stockTake(StockTakeRequest $request)
    {
        $data = $request->all();

        $service = StockTakeService::getService($data['source_type'], $data);
        $res = $service->handle();

        return $this->response($res);
    }

    public function getStockTake(GetStockTakeRequest $request)
    {
        $service = QueryStockTakeService::getService('mix', $request->all());
        $results = $service->handle();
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

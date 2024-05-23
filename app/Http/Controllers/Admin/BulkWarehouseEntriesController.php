<?php

namespace App\Http\Controllers\Admin;

use App\BulkStorageBoxItem;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\InventoryLog;
use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Services\BackendTask\BTaskAdminBulkWarehouseEntriesDelete;
use App\Services\ExcelWriter\BulkWarehouseCommodityWriter;
use App\Warehouse;
use App\Services\Inventory\StockTakeManager\StockTakeManager;
use App\WarehouseEntriesStocktake;
use Illuminate\Http\Request;
use stdClass;
use DB;

class BulkWarehouseEntriesController extends BaseController
{
    use AdminWarehouseEntriesController;

    protected function currentUser()
    {
        return \Auth::guard('admin')->user();
    }

    protected function getResourceModelName()
    {
        return BulkWarehouseEntry::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-warehouse-entries';
    }

    private function doPutAwayTransport(Request $request)
    {
        $id = $request->input('id'); // 清点的 id

        /** @var WarehouseEntriesStocktake $stockTake */
        $stockTake = WarehouseEntriesStocktake::findOrFail($id);
        $stockTakeBoxes = $stockTake->boxes;

        $boxItems = BulkWarehouseEntryBoxItem::select(['id', 'count', 'commodity_id', 'box_id'])
            ->whereIn('box_id', $stockTakeBoxes->pluck('box_id')->toArray())
            ->get()
            ->toArray();
        $isTransport = $request->input('isTransport', false);

        $isTruck = $request->input('isTruck', false);
        $arrivedTruckCount = $request->input('arrivedTruckCount');
        $entry = $stockTakeBoxes->first()->box->entry;

        try {
            $labels = $entry->runCharge([$boxItems, $stockTake->container_standard, $isTruck, $arrivedTruckCount, $isTransport, $stockTake->has_live_unloading_charge]);
        } catch (\Exception $exception) {
            if (!$exception instanceof LogicException && !$exception instanceof InventoryException) {
                Helper::writeLog('put_away', Helper::exceptionMsg($exception));
            }
            throw new LogicException($exception->getMessage());
        }

        return $this->response($labels);
    }

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');
        $isTransport = $request->input('isTransport', false);

        // note: 因为转运头程是先清点后上架， 而非转运头程如何清点还不清楚
        // 那么转运头程先走独立的 doPutAwayTransport ，非转运头程走之前的逻辑不变
        if ($isTransport) {
            return $this->doPutAwayTransport($request);
        }

        // 货柜规格，影响头程计费
        $containerStandard = $request->input('containerStandard');
        // 是否有当场卸柜费
        $hasLiveUnloadingCharge = $request->input('hasLiveUnloadingCharge', false);

        // [{id: 195355,count: 50,commodity_id: 86702,box_id: 191759}]
        // 实到的箱子以及货物（每20箱占据一个箱子储位）
        $boxItems = $request->input('boxItems', []);

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $request->input('isTruck', false);
        $arrivedTruckCount = $request->input('arrivedTruckCount');

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        $isTransport = $request->input('isTransport', false);

        /** @var BulkWarehouseEntry $entry */
        $entry = $this->findResourceById($id);
        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }
        try {
            if (!$isTransport) {
                // 大宗转运的头程产品首次上架不录入尺寸重量
                foreach ($boxItems as $boxItem) {
                    $commodity = BulkCommodity::find($boxItem['commodity_id']);
                    StockTakeManager::validateFirstEntry($entry->warehouse_id, $commodity, $boxItem);
                }
            }
            list($valid, $message) = $entry->validBeforePutAway($isTruck, $isTransport, $arrivedTruckCount, $containerStandard);
            if (!$valid) {
                throw new LogicException($message);
            }
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        try {
            $labels = $entry->runCharge([$boxItems, $containerStandard, $isTruck, $arrivedTruckCount, $isTransport, $hasLiveUnloadingCharge]);
        } catch (\Exception $exception) {
            if (!$exception instanceof LogicException && !$exception instanceof InventoryException) {
                Helper::writeLog('put_away', Helper::exceptionMsg($exception));
            }
            throw new LogicException($exception->getMessage());
        }

        return $this->response($labels);
    }

    // 货物清点
    public function itemsCheck(Request $request, $id)
    {
        $entry = $this->findResourceById($id);
        if ($request->isMethod('post')) {
            $arrive = $request->json();

            \DB::transaction(function () use ($arrive, $entry) {
                foreach ($arrive as $key => $item) {
                    $boxItem = BulkWarehouseEntryBoxItem::find($key);
                    $boxItem->real_count = $item;
                    $boxItem->save();
                }
                $entry->count_status = 2;
                $entry->save();
            });

            return $this->response(['redirect' => '/admin/bulk-warehouse-entries?state=on_shelves'], '清点完成');
        } else {
            if (is_null($entry)) {
                return $this->response([], '未找到对应的入库单，请核对', 404);
            }

            $items = $entry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response(compact('warehouseEntry', 'items'));
        }
    }

    public function spreadBatchDelete(Request $request)
    {
        //只有某些状态的订单可以作废。
        $currentState = $request->input('state');
        if (!$currentState || !in_array($currentState, BulkWarehouseEntry::adminCanDeleteStates())) {
            throw new LogicException('请先选择合适的状态。');
        } else {
            return $this->spreadBatchCommonDeal($request, $currentState, BTaskAdminBulkWarehouseEntriesDelete::class);
        }
    }


    // 查询大宗库存
    public function warehouseCommodities(Request $request)
    {
        $this->validate($request, [
            'userId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId = $request->input('userId');

        if (empty($warehouseId)) {
            $warehouseId = BulkCommodity::currentWarehouse();
        }

        $orderBy = $request->input('orderBy', 'id');
        $orderDir = $request->input('orderDir', 'asc');

        $commodityQuery = BulkCommodity::query()
            ->leftJoin('v2_commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('v2_commodity_warehouses.commodity_id', '=', 'v2_commodities.id')
                    ->where('v2_commodity_warehouses.warehouse_id', $warehouseId)
                    ->whereNull('v2_commodities.deleted_at')
                    ->whereIn('v2_commodity_warehouses.data_type', ['bulk_commodity']);
            })->select([
                "v2_commodities.id",
                "v2_commodities.SKU",
                "v2_commodities.declareChineseName",
                "v2_commodities.declareEnglishName",
                "v2_commodities.barCode",
                "v2_commodities.user_id",
                "v2_commodity_warehouses.sorting_count"
            ]);

        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery->leftJoin('v2_warehouses_storage_box_commodities', function ($join) use ($orderBy, $warehouseId) {
                $whereSource = "";
                if ($orderBy != 'in_stock_count') {
                    $whereSource = "and v2_warehouses_storages.source = '$orderBy'";
                }
                $whereRaw = "v2_warehouses_storage_box_commodities.box_id in (
                           select id from v2_warehouses_storage_boxes where container_id in (
                           select id from v2_warehouses_storages where warehouse_id = $warehouseId $whereSource))";
                $join->on('v2_warehouses_storage_box_commodities.commodity_id', '=', 'v2_commodities.id')
                    ->where("v2_warehouses_storage_box_commodities.deleted_at", null)
                    ->where("v2_warehouses_storage_box_commodities.mounted_count", ">", 0)
                    ->whereRaw($whereRaw);
            });
            $orderRaw = "sum(v2_warehouses_storage_box_commodities.mounted_count) $orderDir";
            $orderRaw .= $orderDir == "desc" ? " nulls last" : " nulls first"; # 正确处理 null 值的顺序
            $commodityQuery = $commodityQuery->groupBy(['v2_commodities.id', 'v2_commodity_warehouses.sorting_count'])
                ->orderByRaw($orderRaw)->orderBy('id');
        }

        $commodityQuery
            ->when($isEnabled, function ($query, $isEnabled) {
                return $query->where('state', $isEnabled === 'true' ? 'enabled' : 'disabled');
            })
            ->when($userId, function ($query, $userId) {
                return $query->where('v2_commodities.user_id', $userId);
            })
            ->when($multiSkuOrBarCode, function ($query, $multiSkuOrBarCode) {
                $queryMultiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
                if (count($queryMultiSkuOrBarCode) > 1) {
                    return $query->bySKU($queryMultiSkuOrBarCode);
                }
                return $query->bySKU(array_pop($queryMultiSkuOrBarCode));
            })
            ->when($categoryId, function ($query, $categoryId) {
                return $query->where('category_id', $categoryId);
            })
            ->when($name, function ($query, $name) {
                return $query->where(function ($query) use ($name) {
                    $query->where('declareChineseName', $name)
                        ->orWhere('declareEnglishName', $name);
                });
            });

        if ($exportExcel) {
            $resources = $commodityQuery->get();
        } else {
            $resources = $commodityQuery->paginate(request('perPage', 20));
        }

        $commodityIds = $resources->pluck('id')->toArray();
        $countGroupByType = BulkWarehouseStorage::getCountGroupByType($commodityIds, $warehouseId);
        /** @var BulkCommodity $info */
        foreach ($resources as $info) {
            $info['in_stock_count_detail'] = $countGroupByType[$info->id];
            $info['in_stock_count'] = $countGroupByType[$info->id]['total'];
        }

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            return (new BulkWarehouseCommodityWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code],
                $warehouse->code . '-' . $userId . '-大宗库存列表.csv'
            ))->download();
        }

        return $this->response($resources);
    }

    /**
     * 大宗商品库存批次信息
     * @return \Illuminate\Http\JsonResponse
     * @author wuhuaji
     */
    public function batch($id, Request $request)
    {
        if (empty($id)) {
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $resources = BulkStorageBoxItem::query()->where('commodity_id', $id)
            // 根据关联到的 bulk_storage_boxes 及 bulk_warehouse_storages 表的 warehouse_id 来筛选
            ->whereHas('box', function ($query) use ($warehouseId) {
                $query->whereHas('container', function ($query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                });
            })
            ->paginate(request('perPage', 20));

        foreach ($resources as $item) {
            // 计算库龄
            $item->storage_age = $item->putOnDays();
        }

        return $this->response($resources);
    }

    // 入库单详情
    public function countDetail(Request $request, $id)
    {
        $warehouseEntry = $this->findResourceById($id);
        if (!$warehouseEntry) {
            return $this->response([], '未找到对应的入库单，请核对', 400);
        } else {
            $items = $warehouseEntry->items()->with('commodity')->with('box.entry')->whereHas('box', function ($query) {
                return $query;
            })->whereHas('commodity', function ($query) {
                return $query;
            })->orderBy('id')->get();

            return $this->response($items);
        }
    }
}

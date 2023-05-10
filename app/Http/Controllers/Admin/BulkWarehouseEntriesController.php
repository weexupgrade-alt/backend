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

    public function doPutAway(Request $request)
    {
        $id = $request->input('id');

        // 货柜规格，影响头程计费
        $containerStandard = $request->input('containerStandard');
        // 是否有当场卸柜费
        $hasLiveUnloadingCharge = $request->input('hasLiveUnloadingCharge', false);

        // [{id: 195355,count: 50,commodity_id: 86702,box_id: 191759}]
        // 实到的箱子以及货物（每20箱占据一个箱子储位）
        $boxItems = $request->input('boxItems');

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $request->input('isTruck', false);
        $arrivedTruckCount = $request->input('arrivedTruckCount');

        // 是否为转运，转运头程占据转运专用的箱子储位或卡车储位
        $isTransport = $request->input('isTransport', false);

        /** @var BulkWarehouseEntry $entry */
        $entry = $this->findResourceById($id);

        // 如果为卡车 非转运 批次，必须填写 实到卡板数
        if ($isTruck && !$isTransport && !$arrivedTruckCount) {
            return $this->response([], '实到卡板数必填', 400);
        }

        if (!$entry) {
            return $this->response([], '未找到对应的入库单，请核对', 404);
        }

        if (!$containerStandard && $entry->entry_type == BulkWarehouseEntry::TYPE_FULL) {
            return $this->response([], '货柜规格必填', 400);
        }

        if (!$isTruck && $arrivedTruckCount) {
            return $this->response([], '只有卡车批次才可设置卡车卡板数', 400);
        }

        if ($entry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $entry->is_truck) {
            return $this->response([], '该入库单已上架且为卡车批次，不可重复上架', 400);
        }

        if ($entry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $entry->is_transport != $isTransport) {
            return $this->response([], '该入库单已上架且为转运，不可修改为非转运', 400);
        }

        if ($entry->state == BulkWarehouseEntry::STATE_ON_SHELVES && $entry->container_standard != $containerStandard) {
            return $this->response([], '该入库单已上架且设置货柜规格为' . $entry->container_standard . '，不可修改为' . $containerStandard, 400);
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
        $barCode = $request->input('barCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId      = $request->input('userId');


        $commodityQuery = BulkCommodity::query()
            ->leftJoin('bulk_commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('bulk_commodity_warehouses.commodity_id', '=', 'bulk_commodities.id')
                    ->where('bulk_commodity_warehouses.warehouse_id', $warehouseId);
            })
            ->select(
                "bulk_commodities.id",
                "bulk_commodities.SKU",
                "bulk_commodities.declareChineseName",
                "bulk_commodities.declareEnglishName",
                "bulk_commodities.barCode",
                "bulk_commodities.user_id"
            );

        $orderBy = $request->input('orderBy', 'id');
        $orderDir = $request->input('orderDir', 'asc');
        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery->leftJoin('bulk_storage_box_items', function ($join) use ($orderBy, $warehouseId) {
                $whereSource = "";
                if ($orderBy != 'in_stock_count') {
                    $whereSource = "and bulk_warehouse_storages.source = '$orderBy'";
                }
                $whereRaw = "bulk_storage_box_items.box_id in (
                           select id from bulk_storage_boxes where container_id in (
                           select id from bulk_warehouse_storages where warehouse_id = $warehouseId $whereSource))";
                $join->on('bulk_storage_box_items.commodity_id', '=', 'bulk_commodities.id')
                    ->where("bulk_storage_box_items.deleted_at", null)
                    ->where("bulk_storage_box_items.mounted_count", ">", 0)
                    ->whereRaw($whereRaw);
            });
            $orderRaw = "sum(bulk_storage_box_items.mounted_count) $orderDir";
            $orderRaw .= $orderDir == "desc" ? " nulls last" : " nulls first"; # 正确处理 null 值的顺序
            $commodityQuery = $commodityQuery->groupBy('bulk_commodities.id')
                ->orderByRaw($orderRaw)->orderBy('id');
        }

        if ($isEnabled == 'true') {
            $commodityQuery = $commodityQuery->where('state', 'enabled');
        } elseif ($isEnabled == 'false') {
            $commodityQuery = $commodityQuery->where('state', 'disabled');
        }

        if ($userId) {
            $commodityQuery = $commodityQuery->where('user_id', $userId);
        }

        if ($barCode) {
            $commodityQuery = $commodityQuery->bySKU($barCode);
        }

        if ($categoryId) {
            $commodityQuery = $commodityQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commodityQuery = $commodityQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', 'like', '%' . $name . '%')
                      ->orWhere('declareEnglishName', 'like', '%' . $name . '%');
            });
        }

        if ($exportExcel) {
            $resources = $commodityQuery->get();
        } else {
            $resources =  $commodityQuery->paginate(request('perPage', 20));
        }


        foreach ($resources as $info) {
            $sql = 'select a."source",sum(c.mounted_count) as total,c.commodity_id from bulk_warehouse_storages a
	 inner join bulk_storage_boxes b on a.id=b.container_id
	 inner join bulk_storage_box_items c on b.id=c.box_id
     inner join bulk_warehouse_storages w on b.container_id=w.id
	 where b.deleted_at is null and commodity_id= ' . $info->id . ' and w.warehouse_id= ' . $warehouseId . '
	 GROUP BY a."source",c.commodity_id
	 ORDER BY c.commodity_id';
            $res = DB::select($sql);
            $du = array_column($res, 'total', "source");

            if (!array_key_exists('bulk_warehouse_entry', $du)) {
                $du['bulk_warehouse_entry'] = 0;
            }

            if (!array_key_exists('from_commodity', $du)) {
                $du['from_commodity'] = 0;
            }

            if (!array_key_exists('return_plan_entry', $du)) {
                $du['return_plan_entry'] = 0;
            }

            $info['in_stock_count'] = array_sum(array_column($res, 'total'));
            $info['in_stock_count_detail'] = $du;
        }

        if ($exportExcel) {
            return (new BulkWarehouseCommodityWriter(
                ['resources' => $resources, 'warehouseId' => $warehouseId],
                $userId . '大宗库存列表.csv'
            ))->download();
        }

        return $this->response($resources);
    }

    /**
     * 大宗商品库存批次信息
     * @author wuhuaji
     * @return \Illuminate\Http\JsonResponse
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
            $item->storage_age =  $item->putOnDays();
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

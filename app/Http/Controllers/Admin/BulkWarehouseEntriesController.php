<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\AdminWarehouseEntriesController;
use App\Rules\SnowflakeId;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommoditiesExcelWriter;
use App\Services\BackendTask\BTaskAdminBulkWarehouseEntriesDelete;
use App\Services\ExcelWriter\BulkWarehouseCommodityWriter;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

class BulkWarehouseEntriesController extends WarehouseEntriesController
{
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
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId = $request->input('userId');

        $storageArea = $request->input('storageArea');
        $containerId = $request->input('containerId');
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

        // 查询储位时，因为需要返回库存总数，不能直接JOIN查询，所以需要先查询出commodity_id，再做库存总数查询
        $queryCommodityIds = [];
        if ($containerId && $storageArea) {
            $tmpIds = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
                ->whereHas('box.container', function (Builder $query) use ($containerId, $warehouseId) {
                    $query->where('warehouse_id', $warehouseId)
                        ->where(function (Builder $query) use ($containerId) {
                            $query->where('container_id', $containerId)
                            ->orWhere('letter_container_id', $containerId);
                        });
                })
                ->where('storage_area', $storageArea) // 目前大宗的数据该字段为 null 字段同步以后可用
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->unique()
                ->toArray();
            $queryCommodityIds = $tmpIds;
        } elseif ($containerId) {
            $tmpIds = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
                ->whereHas('box.container', function (Builder $query) use ($containerId, $warehouseId) {
                    $query->where('warehouse_id', $warehouseId)
                        ->where(function (Builder $query) use ($containerId) {
                            $query->where('container_id', $containerId)
                            ->orWhere('letter_container_id', $containerId);
                        });
                })
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        } elseif ($storageArea) {
            $tmpIds = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
                ->whereHas('box.container', function (Builder $query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                })
                ->where('storage_area', $storageArea) // 目前大宗的数据该字段为 null 字段同步以后可用
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        }

        if (!empty($queryCommodityIds)) {
            $commodityQuery->whereIn('v2_commodities.id', $queryCommodityIds);
        } elseif ($containerId || $storageArea) {
            // 指定储位信息，没有查到储位，也就没有产品数据，返回空
            return $this->response(['data' => ['data' => [],'total' => 0]]);
        }

        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery
                ->leftJoin('v2_warehouses_storage_box_commodities', function ($join) use ($orderBy, $warehouseId) {
                    $whereSource = "";
                    if ($orderBy != 'in_stock_count') {
                        $whereSource = "and v2_warehouses_storage_box_commodities.source = '$orderBy'";
                    }
                    $whereRaw = "v2_warehouses_storage_box_commodities.box_id in (
                    select id from v2_warehouses_storage_boxes where container_id in (
                        select id from v2_warehouses_storages where warehouse_id = $warehouseId
                    )
                )
                $whereSource";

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

        // 获取产品的流通区、密集区储位信息
        $rackContainers = BulkWarehouseStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();
        $stackContainers = BulkWarehouseStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();

        /** @var BulkCommodity $info */
        foreach ($resources as $info) {
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count_detail = $countGroupByType[$info->id];
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->in_stock_count = $countGroupByType[$info->id]['total'];
            // 储位信息
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->has_container_rack = key_exists($info->id, $rackContainers);
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->container_rack = $info->has_container_rack ? $rackContainers[$info->id] : null;
            /** @psalm-suppress UndefinedMagicPropertyAssignment */
            $info->has_container_stack = key_exists($info->id, $stackContainers);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            //创建任务
            $user = Auth::guard('admin')->user();
            $dataRedis['list'] = (new BulkWarehouseCommodityWriter(
                [
                    'resources'     => $resources,
                    'warehouseId'   => $warehouseId,
                    'warehouseCode' => $warehouse->code
                ],
                BulkWarehouseCommoditiesExcelWriter::$name
            ))->toDataArray();
            try {
                $makeData = BulkWarehouseCommoditiesExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'multiSkuOrBarCode' => $multiSkuOrBarCode,
                            'categoryId'        => $categoryId,
                            'name'              => $name,
                            'isEnabled'         => $isEnabled,
                            'warehouseId'       => $warehouseId,
                            'userId'            => $userId,
                            'storageArea'       => $storageArea,
                            'containerId'       => $containerId,
                            'perPage'           => $containerId,
                            'orderBy'           => $orderBy,
                            'orderDir'          => $orderDir,
                        ],
                        'concurrency' => BulkWarehouseCommoditiesExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $warehouse->code .
                    '-' . $userId . '-' . BulkWarehouseCommoditiesExcelWriter::$name;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(BulkWarehouseCommoditiesExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    BulkWarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
        }

        return $this->response($resources);
    }

    /**
     * @deprecated 大宗小包合并，大宗批次查询被废弃
     * 大宗商品库存批次信息
     * @return \Illuminate\Http\JsonResponse
     * @author wuhuaji
     */
    public function batch($id, Request $request)
    {
        Helper::deprecatedLog('Admin.BulkWarehouseEntriesController.batch');
        if (empty($id)) {
            return $this->response([], '商品ID必传', 400);
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $resources = BulkStorageBoxItem::query() /** @phpstan-ignore-line */
            ->with([
                'box',
                'box.container',
            ])
            ->where('commodity_id', $id)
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
            $item->join_container_id = $item->box->container->join_container_id;
        }

        return $this->response($resources);
    }

}

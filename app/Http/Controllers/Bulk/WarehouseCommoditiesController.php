<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkCommodityStorageRecordsExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommodityHomeExcelWriter;
use App\Services\ExcelWriter\BulkCommodityStorageRecordsWriter;
use App\Services\ExcelWriter\BulkWarehouseCommodityHomeWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Exception;
use Illuminate\Support\Facades\Auth;
use DB;
use Illuminate\Http\Request;

class WarehouseCommoditiesController extends BaseController
{
    // 大宗库存查询
    /**
     * @throws LogicException
     */
    public function index(Request $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $categoryId = $request->input('categoryId');
        $name = $request->input('name');
        $isEnabled = $request->input('isEnabled');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $userId = Auth::user()->id;
        $commodityQuery = BulkCommodity::query()->where("v2_commodities.user_id", $userId)
            ->leftJoin('v2_commodity_warehouses', function ($join) use ($warehouseId) {
                $join->on('v2_commodity_warehouses.commodity_id', '=', 'v2_commodities.id')
                    ->where('v2_commodity_warehouses.warehouse_id', $warehouseId);
            })
            ->select([
                "v2_commodities.id",
                "v2_commodities.SKU",
                "v2_commodities.declareChineseName",
                "v2_commodities.declareEnglishName",
                "v2_commodities.barCode",
                "v2_commodities.user_id",
                "v2_commodity_warehouses.sorting_count"
            ]);
        $orderBy = $request->input('orderBy', 'id');
        $orderDir = $request->input('orderDir', 'asc');

        // 如果 order_by 在 ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'] 中，则按照对应库存数量排序
        if (in_array($orderBy, ['in_stock_count', 'bulk_warehouse_entry', 'from_commodity', 'return_plan_entry'])) {
            $commodityQuery = $commodityQuery->leftJoin('v2_warehouses_storage_box_commodities', function ($join) use ($orderBy, $warehouseId) {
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

        if ($isEnabled == 'true') {
            $commodityQuery = $commodityQuery->where('state', 'enabled');
        } elseif ($isEnabled == 'false') {
            $commodityQuery = $commodityQuery->where('state', 'disabled');
        }

        if ($multiSkuOrBarCode) {
            $queryBarCode = explode(',', $multiSkuOrBarCode);
            if (count($queryBarCode) > 1) {
                // 多选
                $commodityQuery = $commodityQuery->bySKU($queryBarCode);
            } else {
                // 单选
                $qBarCode = array_pop($queryBarCode);
                $commodityQuery = $commodityQuery->bySKU($qBarCode);
            }
        }

        if ($categoryId) {
            $commodityQuery = $commodityQuery->where('category_id', $categoryId);
        }

        if ($name) {
            $commodityQuery = $commodityQuery->where(function ($query) use ($name) {
                $query->where('declareChineseName', $name)
                    ->orWhere('declareEnglishName', $name);
            })
                ->where('v2_commodities.user_id', Auth::user()->id)
                ->orderBy('id');
        }

        $commodityQuery = $commodityQuery->orderBy('id');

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
            $userId = Auth::user()->id;
            try {
                $dataRedis['exportName'] = $warehouse->code . '-' . $userId .
                    BulkWarehouseCommodityHomeExcelWriter::$name;
                $dataRedis['list'] =  (new BulkWarehouseCommodityHomeWriter(
                    ['resources' => $resources, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code],
                    $warehouse->code . '-' . $userId . '-' . $dataRedis['exportName']
                ))->toDataArray();
                $makeData = BulkWarehouseCommodityHomeExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    auth()->user(),
                    [
                        'taskHash' => [
                            'multiSkuOrBarCode' => $multiSkuOrBarCode,
                            'categoryId'        => $categoryId,
                            'name'              => $name,
                            'warehouseId'       => $warehouseId,
                            'exportExcel'       => $exportExcel,
                        ],
                        'concurrency' => BulkWarehouseCommodityHomeExcelWriter::$concurrency,
                    ]
                );
                $dataRedis['id'] = $makeData->getModelId();
                $res = (new AsyncTaskService())
                    ->redisLPush(BulkWarehouseCommodityHomeExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    BulkWarehouseCommodityHomeExcelWriter::$name .
                    "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]
                );
                Helper::writeLog(BulkWarehouseCommodityHomeExcelWriter::TYPE, $message);
                throw new LogicException($e->getMessage());
            }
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

        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $resources = BulkStorageBoxItem::query()->where('commodity_id', $id)->where('mounted_count', '>', 0)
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
}

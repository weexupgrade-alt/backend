<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\OutboundOrder;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\CommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseCommoditiesHomeExcelWriter;
use App\Services\ExcelWriter\WarehouseCommodityHomeWriter;
use App\Services\ExcelWriter\WarehouseCommodityWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

trait WarehouseCommoditiesTrait
{
    use ResponseJSON;

    public function getIndexList($request, $params = [])
    {
        $barCode     = $request->input('barCode');
        $isEnabled   = $request->input('enabled');
        $exportExcel = $request->input('exportExcel', false);
        $chineseName = $request->input('chineseName');
        $englishName = $request->input('englishName');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $perPage     = $request->input('perPage', 20);
        $orderBy     = $request->input('orderBy');
        $orderDir    = $request->input('orderDir');

        // CLIENT 端指定
        $userId = isset($params['userId']) ? $params['userId'] : null;
        $isUser = isset($params['isUser']) ? $params['isUser'] : false;
        // HOST 端请求参数
        $containerId = isset($params['containerId']) ? $params['containerId'] : null;
        $storageArea = isset($params['storageArea']) ? $params['storageArea'] : null;

        $query = Commodity::query();

        // 查询储位时，因为需要返回库存总数，不能直接JOIN查询，所以需要先查询出commodity_id，再做库存总数查询
        $queryCommodityIds = [];
        if ($containerId && $storageArea) {
            $tmpIds = WarehousesStorageCommodity::where('warehouse_id', $warehouseId)
                ->where('storage_area', $storageArea)
                ->where('container_id', $containerId)
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->unique()
                ->toArray();
            $queryCommodityIds = $tmpIds;
        } elseif ($containerId) {
            $tmpIds = WarehousesStorageCommodity::where('warehouse_id', $warehouseId)
                ->where('container_id', $containerId)
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        } elseif ($storageArea) {
            $tmpIds = WarehousesStorageCommodity::where('warehouse_id', $warehouseId)
                ->where('storage_area', $storageArea)
                ->whereNull('released_at')
                ->pluck('commodity_id')
                ->toArray();
            $queryCommodityIds = array_unique(array_merge($queryCommodityIds, $tmpIds));
        }
        if (!empty($queryCommodityIds)) {
            $query->whereIn('id', $queryCommodityIds);
        } elseif ($containerId || $storageArea) {
            // 指定储位信息，没有查到储位，也就没有产品数据，返回空
            return $this->response(['data' => ['data' => [],'total' => 0]]);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($barCode) {
            $queryBarCodes = explode(',', $barCode);
            // 查询时注意用户隔离，ORWHERE 不能放在外层，会使其他条件失效
            if (count($queryBarCodes) > 1) {
                $query->where(function ($query) use ($queryBarCodes) {
                    $query->whereIn('barCode', $queryBarCodes)->orWhereIn('SKU', $queryBarCodes);
                });
            } else {
                // 单个产品 SKU 或条码 使用模糊查询
                $query->where(function ($query) use ($barCode) {
                    $query->where('barCode', 'like', '%' . $barCode . '%')
                            ->orWhere('SKU', 'like', '%' . $barCode . '%');
                });
            }
        }

        if ($chineseName) {
            $query->where('declareChineseName', $chineseName);
        }

        if ($englishName) {
            $query->where('declareEnglishName', $englishName);
        }

        if ($isEnabled !== null) {
            $queryState = $isEnabled == 'true' ? 'enabled' : 'disabled';
            $query->where('state', $queryState);
        }

        // 在库查询
        $storageQuery = WarehousesStorageCommodity::query()
            ->where('warehouse_id', $warehouseId)
            ->select('warehouse_id', 'commodity_id', DB::raw('sum(mounted_count) as count'))
            ->groupBy('warehouse_id', 'commodity_id');
        $query->leftJoinSub($storageQuery, 'in_stock', function ($join) {
            // 若commodity表(commodities)改名，此处也要改
            $join->on('in_stock.commodity_id', '=', 'v2_commodities.id');
        }) //left join 会有null值的情况，所以用coalesce判断为null返回0，不影响排序判断
        ->select('v2_commodities.*', DB::raw('coalesce(in_stock.count,0) as in_stock_count'));

        // 库存排序
        if ($orderBy == 'in_stock_count') {
            $query->orderBy('in_stock_count', $orderDir);
        } else {
            $query->orderByDesc('v2_commodities.id');
        }
        $result = [];
        if ($exportExcel) {
            $result = $query->get();
        } else {
            $result = $query->paginate($perPage);
        }

        // 取出产品ID，后续批量查询用
        $commodityIds = $result->pluck('id')->toArray();
        // 计算在途的产品数量
        $shippingCounts = DB::table('v2_warehouse_entries')
            ->join('v2_warehouse_entry_boxes', 'v2_warehouse_entries.id', '=', 'v2_warehouse_entry_boxes.entry_id')
            ->join('v2_warehouse_entry_box_items', 'v2_warehouse_entry_boxes.id', '=', 'v2_warehouse_entry_box_items.box_id')
            ->whereNull('v2_warehouse_entries.deleted_at') // 联表查询需要排除已删除的数据
            ->where('v2_warehouse_entries.warehouse_id', $warehouseId)
            ->where('v2_warehouse_entries.state', WarehouseEntry::STATE_SHIPPING)
            ->where("v2_warehouse_entries.data_type", 'commodity')
            ->whereIn('v2_warehouse_entry_box_items.commodity_id', $commodityIds)
            ->select('v2_warehouse_entry_box_items.commodity_id', DB::raw('sum(v2_warehouse_entry_box_items.count) as shipping_count'))
            ->groupBy('v2_warehouse_entry_box_items.commodity_id')
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->shipping_count];
            })->toArray();
        // 计算 need_count 取所有当前未完成订单里 对该货物的需求总数
        $needCounts = DB::table('outbound_orders')
            ->join('order_items', 'outbound_orders.id', '=', 'order_items.orderable_id')
            ->whereNull('outbound_orders.deleted_at') // 联表查询需要排除已删除的数据
            ->where('order_items.orderable_type', OutboundOrder::class)
            ->where('outbound_orders.warehouse_id', $warehouseId)
            ->whereIn('outbound_orders.state', [OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_SORTING, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED])
            ->whereIn('order_items.commodity_id', $commodityIds)
            ->select('order_items.commodity_id', DB::raw('sum(order_items.count) as need_count'))
            ->groupBy('order_items.commodity_id')
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->need_count];
            })->toArray();
        // 计算 sorting_count 为当前占用数量
        $sortingCounts = CommodityWarehouse::where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item->sorting_count];
            })->toArray();
        // 获取产品的流通区、密集区储位信息
        $rackContainers = WarehousesStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();
        $stackContainers = WarehousesStorage::where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereIn('commodity_id', $commodityIds)
            ->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id => $item];
            })->toArray();

        foreach ($result as $item) {
            // 冗余字段赋值
            $item->commodity_id        = $item->id;
            $item->warehouse_id        = $warehouseId;
            // 计算 need_count, sorting_cout, shipping_count
            $item->need_count          = key_exists($item->id, $needCounts) ? $needCounts[$item->id] : 0;
            $item->sorting_count       = key_exists($item->id, $sortingCounts) ? $sortingCounts[$item->id] : 0;
            $item->shipping_count      = key_exists($item->id, $shippingCounts) ? $shippingCounts[$item->id] : 0;
            // 储位信息
            $item->has_container_rack  = key_exists($item->id, $rackContainers);
            $item->container_rack      = $item->has_container_rack ? $rackContainers[$item->id] : null;
            $item->has_container_stack = key_exists($item->id, $stackContainers);
        }

        if ($exportExcel) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $filename = $isUser ? (string)$userId . '-库存导出' : '仓库库存导出';
            $data = ['resources' => $result, 'warehouseId' => $warehouseId, 'warehouseCode' => $warehouse->code];
            if ($isUser) {
                try {
                    $dataRedis['list'] = (new WarehouseCommodityHomeWriter($data, $filename))->toDataArray();
                    $makeData = WarehouseCommoditiesHomeExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        Auth::user(),
                        [
                            'taskHash'    => [
                                'barCode'     => $barCode,
                                'enabled'     => $isEnabled,
                                'exportExcel' => $exportExcel,
                                'chineseName' => $chineseName,
                                'englishName' => $englishName,
                                'warehouseId' => $warehouseId,
                                'perPage'     => $perPage,
                                'orderBy'     => $orderBy,
                                'orderDir'    => $orderDir,
                            ],
                            'concurrency' => WarehouseCommoditiesHomeExcelWriter::$concurrency
                        ]
                    );
                    $dataRedis['id'] = $makeData->getModelId();
                    $dataRedis['exportName'] = $filename;
                    // 抛入异步服务处理excel导出
                    $res = (new AsyncTaskService())->redisLPush(WarehouseCommoditiesHomeExcelWriter::TYPE, $dataRedis);
                    return $this->response([
                        'res' => $res,
                        'task_name' => $dataRedis['exportName'],
                        'id' => $makeData->getModelId()]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        WarehouseCommoditiesHomeExcelWriter::$name .
                        "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_WATERMARK,
                            Feishu::TAG_OUTBOUND_ORDER
                        ]
                    );
                    Helper::writeLog(WarehouseCommoditiesHomeExcelWriter::TYPE, $message);
                    throw new \App\Exceptions\LogicException($e->getMessage());
                }
            }
            $user = Auth::guard('admin')->user();
            try {
                $filename = WarehouseCommoditiesExcelWriter::$name;
                $dataRedis['list'] = (new WarehouseCommodityWriter($data, $filename))->toDataArray();
                $makeData = WarehouseCommoditiesExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => [
                            'barCode'     => $barCode,
                            'enabled'     => $isEnabled,
                            'exportExcel' => $exportExcel,
                            'chineseName' => $chineseName,
                            'englishName' => $englishName,
                            'warehouseId' => $warehouseId,
                            'perPage'     => $perPage,
                            'orderBy'     => $orderBy,
                            'orderDir'    => $orderDir,
                        ],
                        'concurrency' => WarehouseCommoditiesExcelWriter::$concurrency
                    ]
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $filename;
                // 抛入异步服务处理excel导出
                $res = (new AsyncTaskService())
                    ->redisLPush(WarehouseCommoditiesExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    WarehouseCommoditiesExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]
                );
                Helper::writeLog(WarehouseCommoditiesExcelWriter::TYPE, $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        return $this->response($result);
    }
}

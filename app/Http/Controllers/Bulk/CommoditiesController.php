<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Exceptions\InventoryException;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\Models\WarehouseStorageTask;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkCommodityStorageRecordsExcelWriter;
use App\Services\AsyncTask\ExcelWriter\CommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\HostUserStatementsExcelWriter;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\ExcelWriter\BulkCommodityStorageRecordsWriter;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\UniqueCommodity;
use App\User;
use App\UserBill;
use App\Warehouse;
use Auth;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class CommoditiesController extends \App\Http\Controllers\Admin\CommoditiesController
{
    use \App\Http\Controllers\Traits\CommoditiesController;


    // 大转小
    // @update 20240915 关闭大小转换入口
//    public function changeType($id, Request $request)
//    {
//        Validator::make(
//            $request->all(),
//            [
//                'count' => [
//                    'required',
//                    'numeric',
//                    'min:1',
//                    'max:100000'
//                ],
//            ],
//            [
//                'count.required' => '转移数量必须填写',
//                'count.numeric' => '转移数量格式错误，请重新检查',
//                'count.min' => '最少转移一个商品',
//                'count.max' => '商品最多不能超过10万个',
//            ]
//        )->validate();
//
//        $changeCount = $request->input('count');
//        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
//        $type = $request->input('type', null);
//        if (!in_array($type, WarehouseStorageTask::putAwayCommoditySource())) {
//            return $this->response([], '请传入转换类型', 400);
//        }
//
//        $bulkCommodity = $this->findResourceById($id);
//
//        // 如果产品正处于合并期间，则不允许操作小转大
//        CommodityMergeBuCreatedObserver::isCommodityExits($bulkCommodity->id);
//
//        if (!$changeCount) {
//            return $this->response([], '转换失败, 转换数量必须大于0. ', 400);
//        }
//
//        $commodityTotalCount = $bulkCommodity->availableCount($warehouseId);
//        if ($changeCount > $commodityTotalCount) {
//            throw new LogicException("非转运储位中未锁定库存数量不足（{$commodityTotalCount}），转换失败", 422);
//        }
//
//        // 如果同样的 SKU有商品，那么看下现有小包商品的归属是否正确
//        $commonCommodity = Commodity::where('SKU', $bulkCommodity->SKU)->first();
//
//        if ($commonCommodity && $commonCommodity->user_id != auth()->id()) {
//            throw new LogicException("SKU is exists, please choose new one.");
//        }
//
//        // 如果小包商品不存在，在此新建
//        if (!$commonCommodity) {
//            if (
//                CommodityPlan::query()
//                    ->where('from_commodity_id', $bulkCommodity->id)
//                    ->whereIn('state', [
//                        CommodityPlan::STATE_DRAFT,
//                        CommodityPlan::STATE_PROCESSING,
//                        CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
//                    ])
//                    ->exists()
//            ) {
//                throw new LogicException("不能进行转换，大宗商品有进行中的产品处理计划", 422);
//            }
//
//            $data = $bulkCommodity->toArray();
//            $attributes = BulkCommodity::changeAbleColumns();
//
//            // 筛选能够作为转化参数的数据
//            $data = array_filter($data, function ($v, $key) use ($attributes) {
//                return in_array($key, $attributes);
//            }, ARRAY_FILTER_USE_BOTH);
//            $data['barCode'] = $bulkCommodity->barCode;
//
//            $commonCommodity = new Commodity($data);
//            // 后期通过 unique_commodity_id 关联关系来进行最终合并
//            $commonCommodity->unique_commodity_id = $bulkCommodity->unique_commodity_id;
//            $commonCommodity->save();
//        }
//
//        // 到这里就行，创建一个任务就结束
//        // 2. 找一个地方，任务开始执行，给个推荐储位，去查找商品，如果能找到商品，那么走后续上架的推荐， 如果是新商品，那么走新商品首次上架的推荐，在这一步创建商品
//        // 2. 在这里要再次判断库存是否充足。
//        $task = WarehouseStorageTask::generate($id, $changeCount, $warehouseId, $id, $type, false);
//        MessageHelper::notifyCreateCommodityChangeType(WarehouseStorageTask::getChangeTypeName($type), $bulkCommodity->user_id, $warehouseId);
//        return $this->response($task);
//    }

    public function addBarcodes(Request $request)
    {
        $commodity = $this->findResourceById($request->input('id'));
        $barcodes = $request->input('barcodes');

        // 该功能会产生新的 SKU 重复的商品，查询 request_log 近半年没有使用，也不符合后期的 SKU 条码唯一的业务逻辑，暂时停用避免产生脏数据
        throw new LogicException('该功能暂时停用');

        /** @phpstan-ignore-next-line */
        $barcodes = explode("\n", $barcodes);

        $data = $commodity->toArray();

        $attributes = BulkCommodity::changeAbleColumns();

        // 筛选能够作为转化参数的数据
        $data = array_filter($data, function ($v, $key) use ($attributes) {
            return in_array($key, $attributes);
        }, ARRAY_FILTER_USE_BOTH);

        foreach ($barcodes as $barcode) {
            $data['barCode'] = trim($barcode);
            $newCommodity = new BulkCommodity($data);
            $newCommodity->save();
        }

        return $this->response();
    }

    /**
     * @deprecated 大宗小包合并，大宗出入库日志方法废弃。
     * 大宗商品出入库记录
     * @throws LogicException
     */
    public function storageRecords(Request $request)
    {
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $changeMethod = $request->input('changeMethod', '');
        $queryType = $request->input('queryType');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $exportExcel = $request->input('exportExcel', false);
        $queryDateRange = $request->input('queryDateRange');

        $query = BulkWarehouseInventoryLog::query()
            ->with('commodity')
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE
            ])
            ->where('warehouse_id', $warehouseId)->where('user_id', auth()->id());

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $commodityQuery = BulkCommodity::query();
            if (count($multiSkuOrBarCode) > 1) {
                $commodityQuery->whereIn('barCode', $multiSkuOrBarCode)
                    ->orWhereIn('SKU', $multiSkuOrBarCode);
            } else {
                $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                $commodityQuery->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                    ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
            }
            $commodityIds = $commodityQuery->pluck('id')->toArray();
            $query->whereIn('commodity_id', $commodityIds);
        }

        if ($changeMethod) {
            if (in_array($changeMethod, array_column(BulkOutboundOrder::types(), 'type'))) {
                $query->where('order_type', $changeMethod);
            } else {
                $query->where('change_method', $changeMethod);
            }
        }

        if ($queryType == 'in') {
            $query->where('add_quantity', '>', 0);
        }

        if ($queryType == 'out') {
            $query->where('deduce_quantity', '>', 0);
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($exportExcel && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3) {
                throw new LogicException('导出时间范围不能超过三个月');
            }
            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if (!$queryDateRange) {
                $to = \now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $query->whereBetween('created_at', [$from, $to]);
                $queryDateRange = $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
            }

            $records = $query->get();
            try {
                $dataRedis['exportName'] = \auth()->id() .
                    '-' . $warehouseId . '-' . $queryDateRange . '-' . BulkCommodityStorageRecordsExcelWriter::$name;
                $dataRedis['list'] = (new BulkCommodityStorageRecordsWriter($records, $dataRedis['exportName'])
                )->toDataArray();
                $makeData = BulkCommodityStorageRecordsExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    auth()->user(),
                    [
                        'taskHash' => [
                            'barCode'     => $multiSkuOrBarCode,
                            'full'        => $changeMethod,
                            'categoryId'  => $queryType,
                            'name'        => $warehouseId,
                            'isEnabled'   => $queryDateRange,
                            'exportExcel' => $exportExcel,
                        ],
                        'concurrency' => BulkCommodityStorageRecordsExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $res = (new AsyncTaskService())
                    ->redisLPush(BulkCommodityStorageRecordsExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    BulkCommodityStorageRecordsExcelWriter::$name .
                    "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException($e->getMessage());
            }
        }

        $query->orderBy('id', 'desc');

        $logs = $query->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod  */
        $containerIds = $logs->pluck('container_id')->filter(function ($value) {
            // 过滤非 int 类型的记录
            return is_numeric($value);
        });

        // 批量查询储位
        $containers = BulkWarehouseStorage::query()
            ->whereIn('id', $containerIds)
            ->get();

        // 把 containers 变为以 id 为下标的数组
        $containers = collect($containers)->keyBy('id');

        /** @psalm-suppress UndefinedInterfaceMethod */
        $collect = $logs->getCollection()->transform(function ($log) use ($containers) {
            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;

                $log['count'] = $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity;
            }

            // 将返回的 container 内容替换为 join_container_id
            // 如果 container_id 为数字，从 containers 中获取 join_container_id
            if (is_numeric($log->container_id) && isset($containers[$log->container_id])) {
                $log->container = $containers[$log->container_id]->join_container_id;
                $log->container_id = $containers[$log->container_id]->join_container_id;
            } else {
                // 如果 container_id 为非数字类型通过 rawContainer 来获取储位编号
                $rawContainer = $log->rawContainer();
                $log->container = $rawContainer ?? $log->container;
                $log->container_id = $rawContainer ?? $log->container;
            }

            return $log;
        });

        /** @psalm-suppress UndefinedInterfaceMethod */
        $logs->setCollection($collect->values());

        return $this->response($logs);
    }
}

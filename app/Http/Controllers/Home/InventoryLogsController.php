<?php

namespace App\Http\Controllers\Home;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Http\Requests\Home\InventoryLogsController\IndexRequest;
use App\InventoryLog;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\InventoryLogExcelWriter;
use App\Services\ExcelWriter\InventoryLogWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class InventoryLogsController extends BaseController
{
    // 定义零散上架+ 和 零散上架- 字典
    public const SCATTERED_PUT_AWAY_ADD = 'scattered-put-away-add';
    public const SCATTERED_PUT_AWAY_SUB = 'scattered-put-away-sub';
    public function index(IndexRequest $request)
    {
        $queryType = $request->input('queryType');
        $changeMethod = $request->input('changeMethod', '');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

        $startDate = null;
        $endDate = null;

        //$oldModel = new OldWarehouseInventoryLog();
        // 新表旧表对齐字段
        //$fields = Schema::getColumnListing($oldModel->getTable());

        $logsQuery = WarehouseInventoryLog::query()
            ->with('commodity')
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE
            ])
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id)
            ->orderBy('id', 'desc')
            ->hideAutoOperation();

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
            $logsQuery->whereHas('commodity', function (Builder $query) use ($multiSkuOrBarCode) {
                $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                    if (count($multiSkuOrBarCode) > 1) {
                        $query->whereIn('barCode', $multiSkuOrBarCode)
                            ->orWhereIn('SKU', $multiSkuOrBarCode);
                    } else {
                        $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                        $query->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                            ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
                    }
                });
            });
        }

        if ($changeMethod) {
            if (in_array($changeMethod, array_column(BulkOutboundOrder::types(), 'type'))) {
                $logsQuery->where('order_type', $changeMethod);
            } else {
                if (($newChangeMethod = InventoryLog::getCombineAfterChangeMethod($changeMethod)) && !empty($newChangeMethod)) {
                    $logsQuery->whereIn('change_method', $newChangeMethod);
                } elseif (in_array($changeMethod, [self::SCATTERED_PUT_AWAY_ADD, self::SCATTERED_PUT_AWAY_SUB])) {
                    $logsQuery->where('change_method', InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY)
                        ->where($changeMethod == self::SCATTERED_PUT_AWAY_ADD ? 'add_quantity' : 'deduce_quantity', '>', 0);
                } else {
                    $logsQuery->where('change_method', $changeMethod);
                }
            }
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($exportExcel && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3) {
                throw new \App\Exceptions\LogicException('导出时间范围不能超过三个月');
            }

            $logsQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($queryType == 'in') {
            $logsQuery->where('add_quantity', '>', 0);
        }

        if ($queryType == 'out') {
            $logsQuery->where('deduce_quantity', '>', 0);
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            if (!$queryDateRange) {
                $to = \now()->endOfDay();
                $from = $to->copy()->addMonths(-3)->startOfDay();
                $logsQuery->whereBetween('created_at', [$from, $to]);
                $queryDateRange = $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
            }
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::query()->find($warehouseId);
            $data['list'] = (new InventoryLogWriter(
                $logsQuery->with('warehouse')->get(),
                InventoryLogExcelWriter::getExcelName(Auth::user()->id, $warehouse->code)
            ))->toDataArray();
            try {
                $makeData = InventoryLogExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    Auth::user(),
                    [
                        'taskHash' => [
                            'queryType' => $queryType,
                            'changeMethod' => $changeMethod,
                            'queryDateRange' => $queryDateRange,
                            'exportExcel' => $exportExcel,
                            'warehouseId' => $warehouseId,
                            'multiSkuOrBarCode' => $multiSkuOrBarCode,
                        ],
                        'concurrency' => InventoryLogExcelWriter::$concurrency
                    ],
                    $startTime
                );
                $data['id'] = $makeData->getModelId();
                $data['exportName'] = InventoryLogExcelWriter::getExcelName(Auth::user()->id, $warehouse->code);
                $res = (new AsyncTaskService())
                    ->redisLPush(InventoryLogExcelWriter::TYPE, $data);
                return $this->response([
                    'res' => $res,
                    'taskName' => $data['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    InventoryLogExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        $logs = $logsQuery->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod */
        $containerIds = $logs->pluck('container_id')->filter(function ($value) {
            // 过滤非 int 类型的记录
            return is_numeric($value);
        });

        // 批量查询储位
        $containers = WarehousesStorage::query()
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

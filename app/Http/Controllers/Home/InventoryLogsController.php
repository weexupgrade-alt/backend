<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Helper;
use App\Http\Requests\Home\InventoryLogsController\IndexRequest;
use App\InventoryLog;
use App\Models\SfExpress\SfCommodity;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\InventoryLogExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Warehouse\InventoryLogWriter;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use LogicException;

class InventoryLogsController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $queryType = $request->input('queryType');
        $changeMethod = $request->input('changeMethod', '');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

        // 精准查询移除时间限制
        $removeTime = false;
        // 没有传时间的情况下，默认查询最近三个月的订单
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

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
            $removeTime = true;
            $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
            $logsQuery->whereHas('commodity', function (Builder $query) use ($multiSkuOrBarCode) {
                if (SfTools::isSfUser() && count($multiSkuOrBarCode) == 1) {//如果是顺丰账户-支持单个 SKU 模糊查询
                    $singleSKU = $multiSkuOrBarCode[0];
                    $query->where(function (Builder $query) use ($singleSKU) {
                        $query = SfCommodity::sFBySKU($query, $singleSKU);
                        $query->orWhere('barCode', $singleSKU);
                    });
                } else {
                    $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                        // https://github.com/zipto/backend-app/issues/4662 出入库记录，按SKU/条码批量查询，精准匹配，移除模糊查询
                        $query->whereIn('barCode', $multiSkuOrBarCode)
                            ->orWhereIn('SKU', $multiSkuOrBarCode);
                    });
                }
            });
        }

        if ($changeMethod) {
            if (($newChangeMethod = InventoryLog::getCombineAfterChangeMethod($changeMethod)) && !empty($newChangeMethod)) {
                $logsQuery->whereIn('change_method', $newChangeMethod);
            } elseif (in_array($changeMethod, [WarehouseInventoryLog::SCATTERED_PUT_AWAY_ADD, WarehouseInventoryLog::SCATTERED_PUT_AWAY_SUB])) {
                $logsQuery->where('change_method', InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY)
                    ->where($changeMethod == WarehouseInventoryLog::SCATTERED_PUT_AWAY_ADD ? 'add_quantity' : 'deduce_quantity', '>', 0);
            } else {
                $logsQuery->where('change_method', $changeMethod);
            }
        }

        if (!$removeTime) {
            if ($queryDateRange) {
                list($startDate, $endDate) = explode(' - ', $queryDateRange);
                $fromDate = Carbon::parse($startDate)->startOfDay();
                $toDate = Carbon::parse($endDate)->endOfDay();
                // 导出时限制查询范围不能超过三个月
                if ($exportExcel && $fromDate->copy()->endOfDay()->floatDiffInMonths($toDate) > 3) {
                    throw new \App\Exceptions\LogicException(Helper::trans('inventory-logs.index.export-time-range-exceeded'));
                }
            }
            $logsQuery->whereBetween('created_at', [$fromDate, $toDate]);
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
                $toDate = \now()->endOfDay();
                $fromDate = $toDate->copy()->addMonths(-3)->startOfDay();
                $logsQuery->whereBetween('created_at', [$fromDate, $toDate]);
            }
            $ids = $request->input('ids', null);
            if ($ids) {
                $logsQuery->whereIn('id', explode(',', $ids));
            }
            if ($request->input('getIds') === true) { // 获取 IDS 用于大批量产品导出
                return $logsQuery;
            } elseif ($request->input('getExportList') === true) { // 获取导出信息
                // @codingStandardsIgnoreLine
                return (new InventoryLogWriter($logsQuery->with('warehouse')->get(), '出入库记录导出'))->toDataArray();
            } else {
                $params = array_merge(
                    $request->all(),
                    [
                        'warehouseId' => $warehouseId,
                        'UserId'      => Auth::user()->id,
                    ]
                );
                /** @var Warehouse $warehouse */
                $warehouse = Warehouse::query()->find($warehouseId);
                try {
                    $makeData = InventoryLogExcelWriter::makeNew(
                        [SnowflakeService::getInstance()->snowflake->id()],
                        Auth::user(),
                        [
                            'taskHash'    => $params,
                            'concurrency' => InventoryLogExcelWriter::$concurrency
                        ],
                        $startTime
                    );
                    $data['id'] = $makeData->getModelId();
                    $data['params'] = $params;
                    $data['exportName'] = InventoryLogExcelWriter::getExcelName(Auth::user()->id, $warehouse->code);
                    $res = (new AsyncTaskService())
                        ->redisLPush(InventoryLogExcelWriter::TYPE, $data);
                    return $this->response([
                        'res'      => $res,
                        'taskName' => $data['exportName'],
                        'id'       => $makeData->getModelId()
                    ]);
                } catch (LogicException | Exception $e) {
                    $message = $e->getMessage();
                    $traceText = $e->getTraceAsString();
                    Feishu::sendNotifyText(
                        InventoryLogExcelWriter::$name . "异常信息 {$message}",
                        Feishu::LEVEL_WARN,
                        [
                            Feishu::TAG_ASYNC,
                        ]
                    );
                    Helper::writeLog(
                        'async_excel_writer_log',
                        InventoryLogExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                    );
                    throw new \App\Exceptions\LogicException($e->getMessage());
                }
            }
        }

        $logs = $logsQuery->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod */
        $containerIds = $logs->pluck('container_id')->filter(function ($value) {
            // 过滤非 int 类型的记录
            return is_numeric($value);
        });

        // 批量查询储位
        $containers = WarehouseStorage::query()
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

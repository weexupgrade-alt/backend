<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Helper;
use App\Http\Requests\Home\InventoryLogsController\IndexRequest;
use App\InventoryLog;
use App\OldWarehouseInventoryLog;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommodityHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\InventoryLogExcelWriter;
use App\Services\ExcelWriter\InventoryLogWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class InventoryLogsController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

        $startDate = null;
        $endDate = null;

        $oldModel = new OldWarehouseInventoryLog();
        // 新表旧表对齐字段
        $fields = Schema::getColumnListing($oldModel->getTable());

        $logsQuery = WarehouseInventoryLog::query()->select($fields)->with('commodity')
            ->where('warehouse_id', $warehouseId)
            ->where('user_id', Auth::user()->id)
            ->orderBy('id', 'desc')
            ->hideAutoOperation();

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
            $logsQuery->whereHas('commodity', function (Builder $query) use ($multiSkuOrBarCode) {
                $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                    $query->whereIn('barCode', $multiSkuOrBarCode)
                        ->orWhereIn('SKU', $multiSkuOrBarCode);
                });
            });
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $logsQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($queryType == 'in') {
            $logsQuery->where('add_quantity', '>', 0);
        }

        if ($queryType == 'out') {
            $logsQuery->where('deduce_quantity', '>', 0);
        }

        if ($exportExcel) {
            $data['list'] = (new InventoryLogWriter(
                $logsQuery->with('warehouse')->get(),
                InventoryLogExcelWriter::$name
            ))->toDataArray();
            try {
                $makeData = InventoryLogExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    Auth::user(),
                    [
                        'taskHash'    => [
                            'queryType'   => $queryType,
                            'queryDateRange'    => $queryDateRange,
                            'exportExcel'          => $exportExcel,
                            'warehouseId'    => $warehouseId,
                            'multiSkuOrBarCode' => $multiSkuOrBarCode,
                        ],
                        'concurrency' => InventoryLogExcelWriter::$concurrency
                    ]
                );
                $data['id'] = $makeData->getModelId();
                $data['fileName'] = InventoryLogExcelWriter::$name;
                $res = (new AsyncTaskService())
                    ->redisLPush(InventoryLogExcelWriter::TYPE, $data);
                return $this->response([
                    'res' => $res,
                    'task_name' => InventoryLogExcelWriter::$name,
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    InventoryLogExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]
                );
                Helper::writeLog(InventoryLogExcelWriter::TYPE, $message);
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        $logs = $logsQuery->paginate(request('perPage', 20));
        return $this->response($logs);
    }
}

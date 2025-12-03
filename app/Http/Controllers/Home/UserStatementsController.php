<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\UserStatements\GetUserStatementsRequest;
use App\Http\Requests\Home\UserStatements\UserStatementsBillRequest;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\User\ClientUserStatementsExcelWriter;
use App\Services\Global\SnowflakeService;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserStatementsController extends BaseController
{
    public function index(GetUserStatementsRequest $request)
    {
        $service = app('user_panel');

        $warehouseId    = $request->input('warehouseId');
        $statementId    = $request->input('statementId');
        $orderId        = $request->input('orderId');
        $direction      = $request->input('direction');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel    = $request->input('exportExcel', false);
        $page           = $request->input('page', 1);
        $perPage        = $request->input('perPage', 50);
        $currency       = $request->input('currency');

        // 精确查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();
        $operation_type       = $request->input('operation_type');


        $query = [
            'user_id'   => Auth::user()->id,
            'page'      => $page,
            'per_page'  => $perPage,
        ];
        $warehouseId    && $query['warehouse_id']   = $warehouseId;
        $statementId    && $query['statement_id']   = $statementId;
        $orderId        && $query['order_id']       = $orderId;
        $direction      && $query['direction']      = $direction;
        $currency       && $query['currency']       = $currency;

        // 根据流水ID或订单ID查询，属于精确查询，不用限制时间了
        if ($statementId || $orderId) {
            $removeTime = true;
        }

        $operation_type       && $query['operation_type']       = $operation_type;
        if ($queryDateRange) {
            [$createdFrom, $createdTo] = explode(' - ', $queryDateRange);
            $fromDate = Carbon::createFromTimestamp((int)$createdFrom);
            $toDate = Carbon::createFromTimestamp((int)$createdTo);

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('user-statements.index.time-range-exceeded'));
            }
        }

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $query['created_from'] = $fromDate->format('Y-m-d H:i:s');
            $query['created_to'] = $toDate->format('Y-m-d H:i:s');
        }

        if ($exportExcel) {
            // 扣费期间不允许导出用户流水
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
            $startTime = date('Y-m-d H:i:s', time());
            $fileName = $query['user_id'];
            foreach ($query as $k => $v) {
                if (!in_array($k, ['page', 'per_page', 'user_id'])) {
                    $fileName .= '-' . $v;
                }
            }
//            $fileName .= '-statements.csv';
            $service = app('user_panel');
            $res = $service->statementsExport($query);
            try {
                $dataRedis['list'] = $res;
                $makeData = ClientUserStatementsExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    Auth::user(),
                    [
                        'taskHash' => [
                            'query'     => $query,
                        ],
                        'concurrency' => ClientUserStatementsExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = ClientUserStatementsExcelWriter::getExcelName(Auth::user()->id);
                $res = (new AsyncTaskService())
                    ->redisLPush(ClientUserStatementsExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | \Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    ClientUserStatementsExcelWriter::$name . "异常信息 {$message}",
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_ASYNC,
                    ]
                );
                Helper::writeLog(
                    'async_excel_writer_log',
                    ClientUserStatementsExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                );
                throw new \App\Exceptions\LogicException($e->getMessage());
            }
        }

        return $service->getStatements($query);
    }

    public function bill(UserStatementsBillRequest $request)
    {
        $service = app('user_panel');

        $has_paid           = $request->input('has_paid');
        $period_started_at  = $request->input('period_started_at');
        $period_ended_at    = $request->input('period_ended_at');
        $billed_started_at  = $request->input('billed_started_at');
        $billed_ended_at    = $request->input('billed_ended_at');
        $page               = $request->input('page', 1);
        $per_page           = $request->input('per_page', 50);
        $currency           = $request->input('currency');

        $query = [
            'user_id'   => Auth::user()->id,
            'page'      => $page,
            'per_page'  => $per_page,
        ];
        null != $has_paid && $query['has_paid'] = (bool)$has_paid;
        if ($period_started_at && $period_ended_at) {
            $query['period_started_at'] = $period_started_at;
            $query['period_ended_at'] = $period_ended_at;
        }
        if ($billed_started_at && $billed_ended_at) {
            $query['billed_started_at'] = $billed_started_at;
            $query['billed_ended_at'] = $billed_ended_at;
        }
        if ($currency) {
            $query['currency'] = $currency;
        }

        return $service->getBills($query);
    }

    public function invoicesExportByUuid(Request $request)
    {
        $service = app('user_panel');

        $bill_uuid = $request->bill_uuid;

        return $service->invoicesExportByUuid($bill_uuid);
    }
}

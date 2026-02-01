<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\UserStatements\GetUserStatementsRequest;
use App\Http\Requests\Home\UserStatements\UserStatementsBillRequest;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\User\ClientUserStatementsExcelWriter;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\Services\Global\SnowflakeService;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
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
        $exportExcel    = $request->input('exportExcel', false);
        $page           = $request->input('page', 1);
        $perPage        = $request->input('perPage', 50);
        $currency       = $request->input('currency');

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['statementId', 'orderId'], []);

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
        $operation_type       && $query['operation_type']       = $operation_type;

        if ($exportExcel) {
            if ($exportFrom && $exportTo) {
                $query['created_from'] = $exportFrom->format('Y-m-d H:i:s');
                $query['created_to'] = $exportTo->format('Y-m-d H:i:s');
            }
        } elseif ($shouldApply && $indexFrom && $indexTo) {
            $query['created_from'] = $indexFrom->format('Y-m-d H:i:s');
            $query['created_to'] = $indexTo->format('Y-m-d H:i:s');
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
            /** @var UserPanelService $service */
            $service = app('user_panel');
            // 获取请求用户面板的加工参数，用于异步服务使用
            $queryUser = ['query' => $query];
            $service->beforeRequestParamsHandle('POST', $queryUser, "CLIENT", false);
            try {
                $dataRedis['query'] = $queryUser;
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

<?php

namespace App\Http\Controllers\Admin;

use App\DeprecatedUserStatement;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\UserStatementsController\BillRequest;
use App\Http\Requests\Admin\UserStatementsController\EditBillRequest;
use App\Http\Requests\Admin\UserStatementsController\GetUserIdFromOrderIdRequest;
use App\Http\Requests\Admin\UserStatementsController\IndexRequest;
use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\User\HostUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\User\UserStatementWriter;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use App\UserBill;
use App\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserStatementsController extends BaseController
{
    private function getOrderFromOrderId($id)
    {
        $order = null;
        if (substr($id, 0, 2) == 'BA') {
            $order = InboundOrder::where('entryId', $id)->first();
        }
        if (!$order && substr($id, 0, 2) == 'RP') {
            $order = ReturnPlanEntry::where('entryId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'O') {
            $order = OutboundOrder::where('orderId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'B') {
            $order = OutboundOrder::where('orderId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'R') {
            $order = ReturnOrder::where('orderId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'A') {
            $order = InboundOrder::where('entryId', $id)->first();
        }
        return $order;
    }

    /**
     * @deprecated
     * 实际上金额流水是走 app/Http/Controllers/Admin/UserPanelController.php -> takeStatementsTransfer 方法 的
     */
    public function index(IndexRequest $request)
    {
        Helper::deprecatedLog("UserStatementsController@index");
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryStatementId = $request->input('queryStatementId');
        $queryDateRange = $request->input('queryDateRange');
        $queryShopName = $request->input('queryShopName');
        $queryCatgory = $request->input('queryCatgory');

        $exportExcel = $request->input('exportExcel', false);

        // 精确查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $statementsQuery = DeprecatedUserStatement::orderBy('id', 'desc');

        if ($queryOrderId) {
            $statementsQuery->where('order_id', $queryOrderId);
            // 根据订单ID查询，属于精确查询，不用限制时间了
            $removeTime = true;
        }

        if ($queryUserId) {
            $statementsQuery->where('user_id', $queryUserId);
        }

        if ($queryStatementId) {
            $statementsQuery->where('statementId', $queryStatementId);
            // 根据流水ID查询，属于精确查询，不用限制时间了
            $removeTime = true;
        }

        if ($queryShopName) {
            $statementsQuery->whereHas('order', function ($query) use ($queryShopName) {
                $query->where('shop_name', $queryShopName);
            });
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('user-statements.index.time-range-exceeded'));
            }
        }

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $statementsQuery->whereBetween('created_at', [$fromDate, $toDate]);
        }

        if ($queryCatgory) {
            if ($queryCatgory == 'out') {
                $statementsQuery->where('out', '>', 0);
            }

            if ($queryCatgory == 'in') {
                $statementsQuery->where('in', '>', 0);
            }
        }

        if ($exportExcel) {
            Helper::deprecatedLog("UserStatementsController@index-export");
            $startTime = date('Y-m-d H:i:s', time());
            //创建任务
            $user = Auth::guard('admin')->user();
            $fileName = HostUserStatementsExcelWriter::getExcelName($queryUserId ?: $user->id);
            try {
                $dataRedis['list'] = (new UserStatementWriter(
                    $statementsQuery->get(),
                    $fileName
                ))->toDataArray();
                $makeData = HostUserStatementsExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'queryOrderId'     => $queryOrderId,
                            'queryUserId'      => $queryUserId,
                            'queryStatementId' => $queryStatementId,
                            'queryDateRange'   => $queryDateRange,
                            'queryShopName'    => $queryShopName,
                            'queryCatgory'     => $queryCatgory,
                        ],
                        'concurrency' => HostUserStatementsExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $fileName;
                $res = (new AsyncTaskService())
                    ->redisLPush(HostUserStatementsExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    HostUserStatementsExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
        }

        $statements = $statementsQuery->paginate(request('perPage', 20));

        return $this->response($statements);
    }

    public function getUserIdFromOrderId($id, GetUserIdFromOrderIdRequest $request)
    {
        $order = $this->getOrderFromOrderId($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }
        return $this->response(['user_id' => $order->user_id,'currency' => $order->currency]);
    }

    public function store(Request $request)
    {
        $orderId = $request->json('order_id');
        $userId = $request->json('user_id');
        $amount = $request->json('amount');
        $remark = $request->json('remark');

        // 新增传入货币参数
        $currency = $request->get('currency');
        if (empty($currency)) {
            return $this->response([], Helper::trans('user-statements.store.select-currency'), 422);
        }
        if (!in_array($currency, Warehouse::getCurrencyList())) {
            return $this->response([], Helper::trans('user-statements.store.invalid-currency'), 422);
        }

        if (empty($orderId)) {
            $orderId = null;
        }

        if ($orderId) {
            $order = $this->getOrderFromOrderId($orderId);
            if (is_null($order)) {
                throw new LogicException(Helper::trans('user-statements.store.invalid-order-number'));
            }
            if ($order->user_id != $userId) {
                throw new LogicException(Helper::trans('user-statements.store.order-user-mismatch'));
            }
            if ($order->currency != $currency) {
                throw new LogicException(Helper::trans('user-statements.store.currency-mismatch'));
            }
        }

        $user = User::find($userId);

        if (is_null($user)) {
            throw new LogicException(Helper::trans("exceptions.invalid-user-id"));
        }

        if ($amount == 0) {
            throw new LogicException(Helper::trans('user-statements.store.amount-required'));
        }

        try {
            if ($amount > 0) {
                $user->addBalance($amount, $remark, $currency, false, $orderId);
            } elseif ($amount < 0) {
                $mode = UserPanelService::CHARGE_MODE_MUTI;
                $planAmount = -$amount;
                $invoices = [[
                    "name" => "CHARGING_MANUAL",
                    "plan_amount" => $planAmount,
                    "charged_at" => Carbon::now("UTC"),
                    "identifier_type" => "USER_CHARGING",
                    "identifier" => $user->id,
                    "mode" => $mode,
                ]];
                $user->deduceBalance(0, $mode, $invoices, $planAmount, $remark, $currency, $orderId, null, null, true);
            }
        } catch (UserStatementException $exception) {
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $exception->getMessage()]));
        }

        return $this->response();
    }

    public function bill(BillRequest $request)
    {
        $userId = $request->input('user_id');
        $queryDateRange = $request->input('queryDateRange');

        $query = UserBill::orderBy('id', 'desc');

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }
        $bills = $query->paginate(request('perPage', 20));

        return $this->response($bills);
    }


    public function editBill($id, EditBillRequest $request)
    {
        $bill = UserBill::find($id);

        return $this->response($bill);
    }

    public function updateBill(Request $request, $id)
    {
        $bill = UserBill::find($id);
        $bill->remark = $request->input('remark');
        $bill->save();

        return $this->response(['redirect' => url('admin.user-statements.bill')]);
    }
}

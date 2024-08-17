<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Http\Requests\Admin\UserStatementsController\BillRequest;
use App\Http\Requests\Admin\UserStatementsController\EditBillRequest;
use App\Http\Requests\Admin\UserStatementsController\GetUserIdFromOrderIdRequest;
use App\Http\Requests\Admin\UserStatementsController\IndexRequest;
use App\Services\AsyncTask\AsyncTaskService;
use App\Services\AsyncTask\ExcelWriter\HostUserStatementsExcelWriter;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\UserBill;
use App\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use App\UserStatement;
use App\OutboundOrder;
use App\Exceptions\LogicException;
use App\Services\ExcelWriter\UserStatementWriter;
use App\User;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\Services\UserPanel\UserPanelService;
use App\WarehouseEntry;
use Illuminate\Support\Facades\Auth;

class UserStatementsController extends BaseController
{
    private function getOrderFromOrderId($id)
    {
        $order = null;
        if (substr($id, 0, 2) == 'BA') {
            $order = BulkWarehouseEntry::where('entryId', $id)->first();
        }
        if (!$order && substr($id, 0, 2) == 'RP') {
            $order = ReturnPlanEntry::where('entryId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'O') {
            $order = OutboundOrder::where('orderId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'B') {
            $order = BulkOutboundOrder::where('orderId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'R') {
            $order = ReturnOrder::where('orderId', $id)->first();
        }
        if (!$order && substr($id, 0, 1) == 'A') {
            $order = WarehouseEntry::where('entryId', $id)->first();
        }
        return $order;
    }
    public function index(IndexRequest $request)
    {
        $queryOrderId = $request->input('queryOrderId');
        $queryUserId = $request->input('queryUserId');
        $queryStatementId = $request->input('queryStatementId');
        $queryDateRange = $request->input('queryDateRange');
        $queryShopName = $request->input('queryShopName');
        $queryCatgory = $request->input('queryCatgory');

        $exportExcel = $request->input('exportExcel', false);

        $statementsQuery = UserStatement::orderBy('id', 'desc');

        if ($queryOrderId) {
            $statementsQuery->where('order_id', $queryOrderId);
        }

        if ($queryUserId) {
            $statementsQuery->where('user_id', $queryUserId);
        }

        if ($queryStatementId) {
            $statementsQuery->where('statementId', $queryStatementId);
        }

        if ($queryShopName) {
            $statementsQuery->whereHas('order', function ($query) use ($queryShopName) {
                $query->where('shop_name', $queryShopName);
            });
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $statementsQuery->whereBetween('created_at', [$from, $to]);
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
            //创建任务
            $user = Auth::guard('admin')->user();
            try {
                $dataRedis['list'] = (new UserStatementWriter(
                    $statementsQuery->get(),
                    HostUserStatementsExcelWriter::$name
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
                    ]
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = HostUserStatementsExcelWriter::$name;
                $res = (new AsyncTaskService())
                    ->redisLPush(HostUserStatementsExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'task_name' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    HostUserStatementsExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                    [
                        Feishu::TAG_WATERMARK,
                        Feishu::TAG_OUTBOUND_ORDER
                    ]
                );
                Helper::writeLog(HostUserStatementsExcelWriter::TYPE, $message);
                throw new LogicException($e->getMessage());
            }
        }

        $statements = $statementsQuery->paginate(request('perPage', 20));

        return $this->response($statements);
    }

    public function getUserIdFromOrderId($id, GetUserIdFromOrderIdRequest $request)
    {
        $order = $this->getOrderFromOrderId($id);
        if (!$order) {
            throw new LogicException('订单查找失败');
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
            return $this->response([], '请选择赔付货币币种', 422);
        }
        if (!in_array($currency, Warehouse::getCurrencyList())) {
            return $this->response([], '选择的币种不合法', 422);
        }

        if (empty($orderId)) {
            $orderId = null;
        }

        if ($orderId) {
            $order = $this->getOrderFromOrderId($orderId);
            if (is_null($order)) {
                throw new LogicException('无效的订单号 请核对');
            }
            if ($order->user_id != $userId) {
                throw new LogicException('订单号与客户ID不匹配 请核对');
            }
            if ($order->currency != $currency) {
                throw new LogicException('订单号币种与选择的币种不匹配 请核对');
            }
        }

        $user = User::find($userId);

        if (is_null($user)) {
            throw new LogicException(__("exceptions.invalid-user-id"));
        }

        if ($amount == 0) {
            throw new LogicException('请输入调整金额');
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
            throw new LogicException($exception->getMessage());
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

<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Exceptions\UserStatementException;
use App\UserBill;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\UserStatement;
use App\OutboundOrder;
use App\Exceptions\LogicException;
use App\Services\ExcelWriter\UserStatementWriter;
use App\User;
use App\Commodity;

class UserStatementsController extends BaseController
{
    public function index(Request $request)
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
            $statementsQuery->where('order_id', 'like', '%' . $queryOrderId . '%');
        }

        if ($queryUserId) {
            $statementsQuery->where('user_id', $queryUserId);
        }

        if ($queryStatementId) {
            $statementsQuery->where('statementId', 'like', '%' . $queryStatementId . '%');
        }

        if ($queryShopName) {
            $statementsQuery->whereHas('order', function ($query) use ($queryShopName) {
                $query->where('shop_name', 'like', '%' . $queryShopName . '%');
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
            return (new UserStatementWriter($statementsQuery->get(), '金额流水.csv'))->download();
        }

        $statements = $statementsQuery->paginate(50);
        $warehouseId = Commodity::currentWarehouse();

        return view('admin.user-statements.index', compact('statements', 'warehouseId', 'queryOrderId', 'queryUserId', 'queryStatementId', 'queryDateRange', 'queryShopName', 'queryCatgory', 'startDate', 'endDate'));
    }

    public function create()
    {
        return view('admin.user-statements.create');
    }

    public function getUserIdFromOrderId($id)
    {
        $order = OutboundOrder::where('orderId', $id)->first();
        if ($order) {
            return response()->json([
                'data' => $order->user_id
            ]);
        } else {
            $order = BulkOutboundOrder::where('orderId', $id)->first();
            if ($order) {
                return response()->json([
                    'data' => $order->user_id
                ]);
            }
            throw new LogicException('订单查找失败');
        }
    }

    public function store(Request $request)
    {
        $order_id = $request->json('order_id');
        $user_id = $request->json('user_id');
        $amount = $request->json('amount');
        $remark = $request->json('remark');

        if (empty($order_id)) {
            $order_id = null;
        }

        if ($order_id) {
            $order = OutboundOrder::where('orderId', $order_id)->first();
            if (is_null($order)) {
                $order = BulkOutboundOrder::where('orderId', $order_id)->first();
                if (is_null($order)) {
                    throw new LogicException('无效的订单号 请核对');
                }
            }

            if ($order->user_id != $user_id) {
                throw new LogicException('订单号与客户ID不匹配 请核对');
            }
        }

        $user = User::find($user_id);

        if (is_null($user)) {
            throw new LogicException('无效的客户ID 请核对');
        }

        if ($amount == 0) {
            throw new LogicException('请输入调整金额');
        }

        if ($amount > 0) {
            $user->addBalance($amount, $remark, $order_id);
        } elseif ($amount < 0) {
            try {
                $user->deduceBalance(-$amount, $remark, $order_id);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        }

        return response()->json();
    }

    public function bill(Request $request)
    {
        $userId = $request->input('user_id');
        $query = UserBill::orderBy('id', 'desc');

        if ($userId) {
            $query->where('user_id', $userId);
        }
        $bills = $query->paginate(50);
        return view('admin.user-statements.bill', compact('bills', 'userId'));
    }


    public function editBill($id)
    {
        $bill = UserBill::find($id);
        return view('admin.user-statements.bill-edit', compact('bill', 'id'));
    }

    public function updateBill(Request $request, $id)
    {
        $bill = UserBill::find($id);
        $bill->remark = $request->input('remark');
        $bill->save();

        return redirect()->route('admin.user-statements.bill');
    }
}

<?php

namespace App\Http\Controllers\Home;

use App\Services\ExcelWriter\UserStatementRecordWriter;
use App\UserBill;
use App\UserStatementRecord;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\UserStatement;
use Auth;
use Excel;

class UserStatementsController extends BaseController
{
    public function index(Request $request)
    {
        $queryOrderId     = $request->input('queryOrderId');
        $queryUserId      = $request->input('queryUserId');
        $queryStatementId = $request->input('queryStatementId');
        $queryDateRange   = $request->input('queryDateRange');
        $queryShopName    = $request->input('queryShopName');
        $queryCatgory     = $request->input('queryCatgory');
        $exportExcel      = $request->input('exportExcel', false);
        $statementsQuery = UserStatement::where('user_id', Auth::user()->id)->orderBy('id', 'desc');
        $statementrecordsQuery = UserStatementRecord::where('user_id', Auth::user()->id)->orderBy('id', 'desc');

        if ($queryOrderId) {
            $statementsQuery->where('order_id', 'like', '%' . $queryOrderId . '%');
            $statementrecordsQuery->where('order_id', 'like', '%' . $queryOrderId . '%');
        }

        if ($queryUserId) {
            $statementsQuery->where('user_id', $queryUserId);
            $statementrecordsQuery->where('user_id', $queryUserId);
        }

        if ($queryStatementId) {
            $statementsQuery->where('statementId', 'like', '%' . $queryStatementId . '%');
            $statementrecordsQuery->where('statementId', 'like', '%' . $queryStatementId . '%');
        }

        if ($queryShopName) {
            $statementsQuery->whereHas('order', function ($query) use ($queryShopName) {
                $query->where('shop_name', 'like', '%' . $queryShopName . '%');
            });


            $statementrecordsQuery->whereHas('order', function ($query) use ($queryShopName) {
                $query->where('shop_name', 'like', '%' . $queryShopName . '%');
            });
        }

        if ($queryCatgory) {
            if ($queryCatgory == 'out') {
                $statementsQuery->where('out', '>', 0);
                $statementrecordsQuery->where('out', '>', 0);
            }

            if ($queryCatgory == 'in') {
                $statementsQuery->where('in', '>', 0);
                $statementrecordsQuery->where('in', '>', 0);
            }
        }

        $startDate = null;
        $endDate   = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to   = Carbon::parse($endDate)->endOfDay();

            $statementsQuery->whereBetween('created_at', [$from, $to]);
            $statementrecordsQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            $startDate = Carbon::parse($startDate);
            $endDate = Carbon::parse($endDate);

            if ($startDate == null || $endDate == null || $endDate->diffInDays($startDate) > 31) {
                $request->session()->flash('message', '导出记录最多不能超过30天，请核对');
                $request->session()->flash('alert-class', 'danger');
                return back();
            }

            return (new UserStatementRecordWriter($statementrecordsQuery->get(), '金额流水.csv'))->download();
        }


        $statements = $statementsQuery->paginate(50);

        return view('home.user-statements.index', compact('statements', 'queryOrderId', 'queryStatementId', 'queryDateRange', 'queryShopName', 'queryCatgory', 'startDate', 'endDate'));
    }

    public function bill()
    {
        $bills = UserBill::where('user_id', Auth::user()->id)->orderBy('id', 'desc')->paginate(50);
        return view('home.user-statements.bill', compact('bills'));
    }
}

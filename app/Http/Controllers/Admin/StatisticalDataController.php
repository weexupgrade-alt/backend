<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/4/19
 * Time: 下午3:42
 */

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkWarehouseEntryBoxItem;
use App\Commodity;
use App\Http\Requests\Admin\StatisticalDataController\BulkOutboundOrdersRequest;
use App\Http\Requests\Admin\StatisticalDataController\OutboundOrdersRequest;
use App\Http\Requests\Admin\StatisticalDataController\ProfitDetailsRequest;
use App\Http\Requests\Admin\StatisticalDataController\profitStatementsRequest;
use App\Http\Requests\Admin\StatisticalDataController\ReturnPlanEntriesRequest;
use App\Http\Requests\Admin\StatisticalDataController\UserBillsRequest;
use App\StatisticalData;
use App\Services\StatisticsService;
use Carbon\Carbon;
use Log;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Services\ExcelWriter\ProfitStatementWriter;
use Excel;

class StatisticalDataController extends BaseController
{
    private $service;

    public function __construct()
    {
        $this->service = new StatisticsService();
    }

    public function outboundOrders(OutboundOrdersRequest $request)
    {
        $userId = $request->get('userId', '');
        $warehouseId = $request->get('warehouseId', '');

        $commodity = $this->service->getData("commodities", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);
        $warehouseEntry = $this->service->getData("warehouse_entries", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);
        $outboundOrder = $this->service->getData("outbound_orders", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);

        $status = $this->service->getStatus();

        return $this->response(compact('userId', 'warehouseId', 'commodity', 'warehouseEntry', 'outboundOrder', 'status'));
    }

    public function bulkOutboundOrders(BulkOutboundOrdersRequest $request)
    {
        $userId = $request->get('userId', '');
        $warehouseId = $request->get('warehouseId', '');

        $commodity = $this->service->getData("bulk_commodities", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);
        $outboundOrder = $this->service->getData("bulk_outbound_orders", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);

        $status = $this->service->getStatus();

        return $this->response(compact('userId', 'warehouseId', 'commodity', 'outboundOrder', 'status'));
    }

    public function returnPlanEntries(ReturnPlanEntriesRequest $request)
    {
        $userId = $request->get('userId', '');
        $warehouseId = $request->get('warehouseId', '');

        $returnPlanEntry = $this->service->getData("return_plan_entries", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);
        $warehouseStorage = $this->service->getData("bulk_warehouse_storages", ['user_id' => $userId, 'warehouse_id' => $warehouseId]);

        $status = $this->service->getStatus();

        return $this->response(compact('userId', 'warehouseId', 'returnPlanEntry', 'warehouseStorage', 'status'));
    }

    public function userBills(UserBillsRequest $request)
    {
        $userId = $request->get('userId', '');
        $type = $request->get('type', 'count_top');
        $take = $request->get('take', '');

        $topBill = $this->service->getData("user_bills", ['type' => $type, 'user_id' => $userId]);

        $status = $this->service->getStatus();

        return $this->response(compact('userId', 'type', 'take', 'topBill', 'status'));
    }

    public function profitCashedOut(Request $request)
    {
        $cashedAmount = $request->get('cashed_amount');
        $adminUserId = $request->get('admin_user_id');
        if (!$cashedAmount) {
            return $this->response([], '提现金额必填且必须大于0', 400);
        }

        $adminUser = \Auth::guard('admin')->user();

        if (!in_array($adminUser->id, [2, 3, 5])) {
            return $this->response([], '无提现权限', 400);
        }

        $result = $this->service->getData("profit_cashed_out", ['admin_user_id' => $adminUserId, 'cashed_amount' => $cashedAmount], true);

        return $this->response([], $result->message);
    }

    public function profitStatements(profitStatementsRequest $request)
    {
        $adminUserId = "";
        $adminUser = \Auth::guard('admin')->user();

        if ($adminUser->role_id != 1) {
            $adminUserId = $adminUser->id;
        }

        // TODO cashed out 页面
        if ((in_array($adminUser->id, [2, 3, 5])) && $request->get('cashed-out')) {
            return view('admin.statistical.profit-cashed-out');
        }

        $profits = $this->service->getData("profit_statements", ['admin_user_id' => $adminUserId]);

        return $this->response(compact('profits'));
    }

    public function profitDetails(ProfitDetailsRequest $request)
    {
        $adminUserId = $request->get('admin_user_id');
        $userId = $request->get('user_id');
        $createdAt = $request->get('created_at');
        $export = $request->get('export');

        if (!$createdAt) {
            throw new LogicException("Cashed Month required.");
        }

        $adminUser = \Auth::guard('admin')->user();

        // 非超级管理员账号 只能看自己的提成详情
        if ($adminUser->role_id != 1) {
            $adminUserId = $adminUser->id;
        }

        $day = Carbon::parse($createdAt);
        $startedAt = $day->startOfMonth()->toDateString();
        $endedAt = $day->endOfMonth()->toDateString();

        $profits = $this->service->getData("profit_details", [
            'user_id' => $userId,
            'admin_user_id' => $adminUserId,
            'started_at' => $startedAt,
            'ended_at' => $endedAt
        ]);

        if ($export) {
            return (new ProfitStatementWriter($profits, $createdAt . '提成流水明细.csv'))->download();
        }

        return $this->response(compact('profits'));
    }

    public function salesPerformances(Request $request)
    {
        $duration = $request->get('duration', 'day');

        $adminUserId = "";
        $adminUser = \Auth::guard('admin')->user();

        if ($adminUser->role_id != 1) {
            $adminUserId = $adminUser->id;
        }

        $salesPerformances = $this->service->getData("sales_performances", ['admin_user_id' => $adminUserId, 'duration' => $duration]);

        return $this->response(compact('salesPerformances', 'duration'));
    }
}

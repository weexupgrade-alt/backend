<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Business\Recharge\OfflineRechargeManager;
use App\Services\Business\Recharge\RechargeRecordManager;
use App\Services\Business\Recharge\InvoiceManager;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ChargeOrdersController\ApproveRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChargeOrdersController extends Controller
{
    protected $offlineRechargeManager;
    protected $rechargeRecordManager;
    protected $invoiceManager;

    /**
     * 构造函数
     *
     * @param OfflineRechargeManager $offlineRechargeManager
     * @param RechargeRecordManager $rechargeRecordManager
     * @param InvoiceManager $invoiceManager
     */
    public function __construct(
        OfflineRechargeManager $offlineRechargeManager,
        RechargeRecordManager $rechargeRecordManager,
        InvoiceManager $invoiceManager
    ) {
        $this->offlineRechargeManager = $offlineRechargeManager;
        $this->rechargeRecordManager = $rechargeRecordManager;
        $this->invoiceManager = $invoiceManager;
    }

    /**
     * 获取待审核的充值申请列表
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $this->validate($request, [
            'user_id' => 'nullable|integer|exists:users,id',
            'charge_order_id' => 'nullable|string',
            'charge_type' => 'nullable|string|in:online,offline',
            'pay_state' => 'nullable|string|in:unpaid,paid_failed,pending,rejected,paid,issued',
            'statement_id' => 'nullable|string',
            'currency' => 'nullable|string|in:USD,CAD',
            'bank_transaction_no' => 'nullable|string',
            'queryDateRange' => 'nullable|string',
            'invoice_type' => 'nullable|string|in:vat,invoice',
            'invoice_status' => 'nullable|string|in:pending,issued,rejected',
            'remittance_currency' => 'nullable|string|in:USD,CAD,CNY',
            'remittanceDateRange' => 'nullable|string',
            'creator' => 'nullable|string',
            'creditedDateRange' => 'nullable|string',
        ]);

        try {
            $filters = $request->only([
                'user_id', 'charge_order_id', 'charge_type', 'pay_state',
                'statement_id', 'currency', 'bank_transaction_no',
                'queryDateRange','invoice_type','invoice_status','remittance_currency','remittanceDateRange','creator','creditedDateRange'
            ]);
            $perPage = $request->input('per_page', 15);
            $exportExcel = $request->input('exportExcel', false);

            $records = $this->rechargeRecordManager->getUnifiedRechargeRecords(
                null,
                $filters,
                $perPage,
                $exportExcel
            );

            // 清理 appends ，避免追加属性的计算问题
            $records->each(function ($order) {
                $order->user?->setAppends([]);
                $order->creator?->setAppends([]);
            });
            return $this->response($records);
        } catch (\Exception $e) {
            return $this->response([], $e->getMessage(), 500);
        }
    }

    /**
     * 获取充值申请详情
     *
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            // Admin端可以查看任何用户的记录
            $detail = $this->rechargeRecordManager->getRechargeRecordDetail($id, null);
            // 清理 appends ，避免追加属性
            $detail->user?->setAppends([]);
            $detail->creator?->setAppends([]);
            return $this->response($detail);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.record-not-found'), 404);
        }
    }

    /**
     * 审核通过充值申请
     *
     * @param ApproveRequest $request
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function approve(ApproveRequest $request, int $id): JsonResponse
    {

        try {
            $reviewData = $request->only(['bank_transaction_no','service_fee_amount','remittance_amount_credited']);

            $result = $this->offlineRechargeManager->approveOfflineRecharge(
                $id,
                Auth::id(),
                $reviewData
            );

            if ($result) {
                return $this->response([], Helper::trans('offline-recharge.approve-success'));
            } else {
                return $this->response([], Helper::trans('offline-recharge.approve-failed'), 500);
            }
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.approve-failed'), 500);
        }
    }

    /**
     * 拒绝充值申请
     *
     * @param Request $request
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function reject(Request $request, int $id): JsonResponse
    {
        $this->validate($request, [
            'review_comment' => 'required|string|max:1000',
            'review_image' => 'nullable|string|max:1000',
        ]);

        try {
            $rejectReason = $request->only([
                'review_comment',
                'review_image'
            ]);

            $result = $this->offlineRechargeManager->rejectOfflineRecharge(
                $id,
                Auth::id(),
                $rejectReason
            );

            if ($result) {
                return $this->response([], Helper::trans('offline-recharge.reject-success'));
            } else {
                return $this->response([], Helper::trans('offline-recharge.reject-failed'), 500);
            }
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.reject-failed'), 500);
        }
    }

    /**
     * 完成开票申请
     *
     * @param Request $request
     * @param int $id 开票申请ID
     * @return JsonResponse
     */
    public function invoiceApprove(Request $request, int $id): JsonResponse
    {
        $this->validate($request, [
            'invoice_file' => 'required|string',
        ]);

        try {
            $completionData = $request->only(['invoice_file']);

            $result = $this->invoiceManager->completeInvoice(
                $id,
                Auth::id(),
                $completionData
            );

            $chargeOrder = $this->rechargeRecordManager->getRechargeRecordDetail($id, null);
            $chargeOrder->pay_state = 'issued';
            $chargeOrder->save();

            if ($result) {
                return $this->response([], Helper::trans('invoice.complete-success'));
            } else {
                return $this->response([], Helper::trans('invoice.complete-failed'), 500);
            }
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('invoice.complete-failed') . $e->getMessage(), 500);
        }
    }

    /**
     * 标记开票失败
     *
     * @param Request $request
     * @param int $id 开票申请ID
     * @return JsonResponse
     */
    public function invoiceReject(Request $request, int $id): JsonResponse
    {
        $this->validate($request, [
            'review_comment' => 'required|string|max:1000',
            'review_image' => 'nullable|string|max:1000',
        ]);

        try {
            $failReason = $request->only(['review_comment','review_image']);

            $result = $this->invoiceManager->failInvoice($id, Auth::id(), $failReason);

            if ($result) {
                return $this->response([], Helper::trans('invoice.fail-success'));
            } else {
                return $this->response([], Helper::trans('invoice.fail-failed'), 500);
            }
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('invoice.fail-failed') . $e->getMessage(), 500);
        }
    }
}

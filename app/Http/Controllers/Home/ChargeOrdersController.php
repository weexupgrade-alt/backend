<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\Controller;
use App\Services\Business\Recharge\RechargeRecordManager;
use App\Services\Business\Recharge\InvoiceManager;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\ChargeOrder;
use Illuminate\Support\Facades\Auth;

class ChargeOrdersController extends Controller
{
    protected $rechargeRecordManager;
    protected $invoiceManager;

    /**
     * 构造函数
     *
     * @param RechargeRecordManager $rechargeRecordManager
     * @param InvoiceManager $invoiceManager
     */
    public function __construct(
        RechargeRecordManager $rechargeRecordManager,
        InvoiceManager $invoiceManager
    ) {
        $this->rechargeRecordManager = $rechargeRecordManager;
        $this->invoiceManager = $invoiceManager;
    }

    /**
     * 获取充值记录列表
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $this->validate($request, [
            'charge_order_id' => 'nullable|string',
            'charge_type' => 'nullable|string|in:online,offline',
            'pay_state' => 'nullable|string|in:draft,unpaid,paid_failed,pending,rejected,paid',
            'statement_id' => 'nullable|string',
            'currency' => 'nullable|string|in:USD,CAD',
            'bank_transaction_no' => 'nullable|string',
            'queryDateRange' => 'nullable|string',
            'invoice_type' => 'nullable|string|in:vat,invoice',
            'invoice_status' => 'nullable|string|in:uninvoiced,pending,issued,rejected',
            'remittance_currency' => 'nullable|string|in:USD,CAD,CNY',
            'remittanceDateRange' => 'nullable|string',
            'remittance_channel' => 'nullable|string',
            'creator' => 'nullable|string',
            'creditedDateRange' => 'nullable|string',
        ]);

        try {
            $filters = $request->only([
                'charge_order_id', 'charge_type', 'pay_state',
                'statement_id', 'currency', 'bank_transaction_no',
                'queryDateRange','invoice_type','invoice_status','remittance_currency','remittanceDateRange','creator','creditedDateRange'
            ]);

            $perPage = $request->input('per_page', 50);
            $exportExcel = $request->input('exportExcel', false);

            $records = $this->rechargeRecordManager->getUnifiedRechargeRecords(
                Auth::id(),
                $filters,
                $perPage,
                $exportExcel
            );

            if (!$exportExcel) {
                // 清理 appends ，避免追加属性的计算问题
                $records->each(function ($order) {
                    $order->user?->setAppends([]);
                    $order->creator?->setAppends([]);
                });
            }

            return $this->response($records);
        } catch (\Exception $e) {
            return $this->response([], $e->getMessage(), 500);
        }
    }

    /**
     * 获取充值记录详情
     *
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            $detail = $this->rechargeRecordManager->getRechargeRecordDetail($id, Auth::id());

            // 清理 appends ，避免追加属性
            $detail->user?->setAppends([]);
            $detail->creator?->setAppends([]);
            return $this->response($detail);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.record-not-found'), 404);
        }
    }

     /**
     * 提交开票申请
     *
     * @param int $id 充值订单ID
     * @param Request $request
     * @throws LogicException
     */
    public function applyInvoice(int $id, Request $request)
    {
        $this->validate($request, [
            'invoice_type' => 'required|string|in:vat,invoice',
            'company_name' => 'required|string|max:255',
            'tax_number' => 'required_if:invoice_type,vat|string|max:100',
            'registration_number' => 'required_if:invoice_type,invoice|string|max:100',
            'company_address' => 'required_if:invoice_type,invoice|string|max:500',
            'email' => 'nullable|email|max:255',
        ]);

        $data = $request->only([
            'invoice_type', 'company_name',
            'tax_number', 'registration_number', 'company_address', 'email'
        ]);
        $data['charge_order_id'] = $id;
        $data['user_id'] = Auth::id();

        $chargeOrder = $this->rechargeRecordManager->getRechargeRecordDetail($id, Auth::id());

        if ($chargeOrder->pay_state != ChargeOrder::STATUS_PAID) {
            throw new LogicException(Helper::trans('charge-orders.order-cannot-apply-invoice'));
        }

        if (!$chargeOrder->canApplyInvoiceType($data['invoice_type'])) {
            throw new LogicException(Helper::trans('charge-orders.cannot-apply-invoice-type'));
        }

        $invoice = $this->invoiceManager->submitInvoiceApplication($data);

        return $this->response([
            'invoice' => [
                'id' => $invoice->id,
                'charge_order_id' => $invoice->charge_order_id,
                'invoice_type' => $invoice->invoice_type,
                'company_name' => $invoice->company_name,
                'invoice_status' => $invoice->invoice_status,
                'created_at' => $invoice->created_at,
            ]
        ], Helper::trans('invoice.submit-success'));
    }

    public function destroy($id)
    {
        $chargeOrder = $this->rechargeRecordManager->getRechargeRecordDetail($id, Auth::id());
        if ($chargeOrder->pay_state != ChargeOrder::STATUS_DRAFT) {
            throw new LogicException(Helper::trans('charge-orders.order-cannot-destroy'));
        }
        if ($chargeOrder) {
            $chargeOrder->delete();
        }
        return $this->response();
    }
}

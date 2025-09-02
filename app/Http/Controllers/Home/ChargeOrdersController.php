<?php

namespace App\Http\Controllers\Home;

use App\Http\Controllers\Controller;
use App\Services\Business\Recharge\RechargeRecordManager;
use App\Services\Business\Recharge\InvoiceManager;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            'pay_state' => 'nullable|string|in:unpaid,paid_failed,pending,rejected,paid,issued',
            'statement_id' => 'nullable|string',
            'remittance_currency' => 'nullable|string|in:CNY,USD,CAD',
            'bank_transaction_no' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'review_start_date' => 'nullable|date',
            'review_end_date' => 'nullable|date|after_or_equal:review_start_date',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        try {
            $filters = $request->only([
                'charge_order_id', 'charge_type', 'pay_state',
                'statement_id', 'remittance_currency', 'bank_transaction_no',
                'start_date', 'end_date', 'review_start_date', 'review_end_date'
            ]);
            $perPage = $request->input('per_page', 15);

            $records = $this->rechargeRecordManager->getUnifiedRechargeRecords(
                Auth::id(),
                $filters,
                $perPage
            );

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
}

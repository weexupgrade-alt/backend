<?php

namespace App\Services\Business\Recharge;

use App\ChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class RechargeRecordManager
{
    public function getUnifiedRechargeRecords($userId = null, array $filters = [], int $perPage = 15)
    {
        $query = ChargeOrder::with(['invoice', 'user'])
            ->orderBy('created_at', 'desc');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $this->applyFilters($query, $filters);

        return $query->paginate($perPage);
    }

    public function getRechargeRecordDetail(int $chargeOrderId, $userId)
    {

        $query = ChargeOrder::where('id', $chargeOrderId)
            ->with(['invoice', 'reviewer', 'user']);

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $chargeOrder = $query->firstOrFail();


        return $chargeOrder;
    }


    public function searchRechargeRecords(?int $userId, string $keyword, int $perPage = 15)
    {
        $query = ChargeOrder::with(['invoices', 'reviewer', 'user'])
            ->where(function ($q) use ($keyword) {
                $q->where('business_code', 'like', "%{$keyword}%")
                  ->orWhere('payer_name', 'like', "%{$keyword}%")
                  ->orWhere('remittance_channel', 'like', "%{$keyword}%")
                  ->orWhere('bank_transaction_no', 'like', "%{$keyword}%")
                  ->orWhere('review_comment', 'like', "%{$keyword}%");
            })
            ->orderBy('created_at', 'desc');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        return $query->paginate($perPage);
    }

    public function getRechargeRecordsByDateRange(int $userId, string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        if ($start->diffInDays($end) > 90) {
            throw new LogicException(Helper::trans('recharge-record.date-range-too-large'));
        }

        $records = ChargeOrder::where('user_id', $userId)
            ->whereBetween('created_at', [$start, $end])
            ->with(['invoices', 'reviewer'])
            ->orderBy('created_at', 'desc')
            ->get();

        $groupedByDate = $records->groupBy(function ($record) {
            return $record->created_at->format('Y-m-d');
        });

        $result = [];
        foreach ($groupedByDate as $date => $dayRecords) {
            $result[$date] = [
                'records' => $dayRecords->toArray(),
                'count' => $dayRecords->count(),
                'total_amount' => $dayRecords->sum('amount'),
            ];
        }

        return $result;
    }

    protected function applyFilters($query, array $filters): void
    {
        // 客户ID筛选
        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        // 业务编码筛选 (模糊搜索)
        if (isset($filters['charge_order_id'])) {
            $query->where('charge_order_id', 'like', "%{$filters['charge_order_id']}%");
        }

        // 充值方式筛选
        if (isset($filters['charge_type'])) {
            $query->where('charge_type', $filters['charge_type']);
        }

        // 充值状态筛选
        if (isset($filters['pay_state'])) {
            $query->where('pay_state', $filters['pay_state']);
        }

        // 流水号筛选 (模糊搜索)
        if (isset($filters['statement_id'])) {
            $query->where('statement_id', 'like', "%{$filters['statement_id']}%");
        }

        // 充值币种筛选
        if (isset($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }

        if (isset($filters['remittance_currency'])) {
            $query->where('remittance_currency', $filters['remittance_currency']);
        }

        // 水单交易号筛选 (模糊搜索)
        if (isset($filters['bank_transaction_no'])) {
            $query->where('bank_transaction_no', 'like', "%{$filters['bank_transaction_no']}%");
        }

        if (isset($filters['remittance_channel'])) {
            $query->where('remittance_channel', $filters['remittance_channel']);
        }

        // 创建时间范围筛选
        if (isset($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        // 审核时间范围筛选
        if (isset($filters['review_start_date'])) {
            $query->whereDate('review_time', '>=', $filters['review_start_date']);
        }

        if (isset($filters['review_end_date'])) {
            $query->whereDate('review_time', '<=', $filters['review_end_date']);
        }

        if (isset($filters['amount_min'])) {
            $query->where('amount', '>=', $filters['amount_min']);
        }

        if (isset($filters['amount_max'])) {
            $query->where('amount', '<=', $filters['amount_max']);
        }
    }

    protected function canApplyInvoice(ChargeOrder $chargeOrder): bool
    {
        if ($chargeOrder->pay_state !== 'paid') {
            return false;
        }

        $existingInvoices = $chargeOrder->invoice()
            ->whereIn('invoice_status', ['pending', 'processing', 'completed'])
            ->count();

        return $existingInvoices === 0;
    }

    protected function validateExportDateRange(array $filters): void
    {
        if (!isset($filters['start_date']) || !isset($filters['end_date'])) {
            throw new LogicException(Helper::trans('recharge-record.export-requires-date-range'));
        }

        $startDate = Carbon::parse($filters['start_date']);
        $endDate = Carbon::parse($filters['end_date']);

        if ($startDate->diffInDays($endDate) > 90) {
            throw new LogicException(Helper::trans('recharge-record.export-date-range-too-large'));
        }

        if ($startDate->isFuture() || $endDate->isFuture()) {
            throw new LogicException(Helper::trans('recharge-record.future-date-not-allowed'));
        }
    }
}

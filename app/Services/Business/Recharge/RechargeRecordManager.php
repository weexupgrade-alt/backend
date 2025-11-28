<?php

namespace App\Services\Business\Recharge;

use App\ChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use Carbon\Carbon;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\ChargeOrder\ChargeOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\ChargeOrder\ChargeOrderClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\ChargeOrder\ChargeOrderWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\ChargeOrder\ChargeOrderHostWriter;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Internal\Notify\Feishu;
use App\Services\Global\SnowflakeService;
use App\AdminUser;
use App\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RechargeRecordManager
{
    public function getUnifiedRechargeRecords($userId = null, array $filters = [], int $perPage = 15, $export = false)
    {
        $query = ChargeOrder::withTrashed()->with(['invoice', 'bank', 'user' => function ($query) {
            $query->select('id', 'username');
        }, 'creator'  => function ($query) {
            $query->select('id', 'username');
        }])
            ->orderBy('created_at', 'desc');

        if ($userId !== null) {
            $query->where('user_id', $userId);
            $query->where('user_visible', true);
        }

        $result = $this->applyFilters($query, $filters, $export);
        if ($export) {
            return $result;
        }

        return $query->paginate($perPage);
    }

    public function getRechargeRecordDetail(int $chargeOrderId, $userId)
    {

        $query = ChargeOrder::withTrashed()->where('id', $chargeOrderId)
            ->with(['invoice', 'bank', 'user' => function ($query) {
                $query->select('id', 'username');
            }, 'creator'  => function ($query) {
                $query->select('id', 'username');
            }]);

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

    protected function applyFilters($query, array $filters, $export = false)
    {
        $removeTime = false;
        // 客户ID筛选
        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
            $removeTime = true;
        }

        // 业务编码筛选
        if (isset($filters['charge_order_id'])) {
            $query->where('charge_order_id', $filters['charge_order_id']);
            $removeTime = true;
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
            $query->where('statement_id', $filters['statement_id']);
            $removeTime = true;
        }

        // 充值币种筛选
        if (isset($filters['currency'])) {
            $query->where('currency', $filters['currency']);
        }

        // 水单交易号筛选 (模糊搜索)
        if (isset($filters['bank_transaction_no'])) {
            $query->where('bank_transaction_no', $filters['bank_transaction_no']);
            $removeTime = true;
        }

        // 发票类型
        if (isset($filters['invoice_type'])) {
            $query->whereHas('invoice', function ($q) use ($filters) {
                $q->where('invoice_type', $filters['invoice_type']);
            })->with(['invoice' => function ($q) use ($filters) {
                $q->where('invoice_type', $filters['invoice_type']);
            }]);
        }

        // 汇款币种
        if (isset($filters['remittance_currency'])) {
            $query->where('remittance_currency', $filters['remittance_currency']);
            $removeTime = true;
        }
        // 收款渠道
        if (isset($filters['remittance_channel'])) {
            $query->where('remittance_channel', $filters['remittance_channel']);
            $removeTime = true;
        }
        // 创建者
        if (isset($filters['creator'])) {
            $query->whereHas('creator', function ($q) use ($filters) {
                $q->where('username', 'like', "%{$filters['creator']}%");
            });
            $removeTime = true;
        }

        // 发票类型
        if (isset($filters['invoice_status'])) {
            if ($filters['invoice_status'] === 'uninvoiced') {
                // 已充值，未申请开票
                $query->where('pay_state', ChargeOrder::STATUS_PAID)->whereDoesntHave('invoice');
            } else {
                $query->whereHas('invoice', function ($q) use ($filters) {
                    $q->where('invoice_status', $filters['invoice_status']);
                })->with(['invoice' => function ($q) use ($filters) {
                    $q->where('invoice_status', $filters['invoice_status']);
                }]);
            }
        }

        // 创建时间范围筛选
        if (isset($filters['remittanceDateRange'])) {
            [$startDate, $endDate] = explode(' - ', $filters['remittanceDateRange']);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($export && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3 && !$removeTime) {
                throw new LogicException(Helper::trans("charge-orders.index.export-time-range-exceeded"));
            }
            $query->whereBetween('remittance_date', [$from, $to]);
            $removeTime = true;
        }

        // 充值时间范围筛选
        if (isset($filters['creditedDateRange'])) {
            [$startDate, $endDate] = explode(' - ', $filters['creditedDateRange']);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($export && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3 && !$removeTime) {
                throw new LogicException(Helper::trans("charge-orders.index.export-time-range-exceeded"));
            }
            $query->whereBetween('paid_at', [$from, $to]);
            $removeTime = true;
        }

        // 创建时间范围筛选
        if (isset($filters['queryDateRange'])) {
            [$startDate, $endDate] = explode(' - ', $filters['queryDateRange']);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            // 导出时限制查询范围不能超过三个月
            if ($export && $from->copy()->endOfDay()->floatDiffInMonths($to) > 3 && !$removeTime) {
                throw new LogicException(Helper::trans("charge-orders.index.export-time-range-exceeded"));
            }
            $query->whereBetween('created_at', [$from, $to]);
            $removeTime = true;
        }

        if ($export) {
            $startTime = date('Y-m-d H:i:s', time());

            $isAdmin = false;
            if (\Auth::guard('admin')->check()) {
                /** @var AdminUser $user */
                $user = \Auth::guard('admin')->user();
                $isAdmin = true;
            } else {
                /** @var User $user */
                $user = \Auth::user();
            }
            $excelWriterClass = $isAdmin ? ChargeOrderExcelWriter::class : ChargeOrderClientExcelWriter::class;
            $writerClass = $isAdmin ? ChargeOrderHostWriter::class : ChargeOrderWriter::class;
            $data['exportName'] = $excelWriterClass::getExcelName(isset($filters['user_id']) ? $filters['user_id'] : $user->id, null);
            $data['list'] = (new $writerClass($query->get(), $data['exportName']))->toDataArray();
            //创建任务
            try {
                $makeData = $excelWriterClass::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash'    => $filters,
                        'concurrency' => $excelWriterClass::$concurrency
                    ],
                    $startTime
                );
                $data['id'] = $makeData->getModelId();
                $res = (new AsyncTaskService())
                    ->redisLPush($excelWriterClass::TYPE, $data);
                return [
                    'res' => $res,
                    'taskName' => $data['exportName'],
                    'id' => $makeData->getModelId()
                ];
            } catch (LogicException | \Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    $excelWriterClass::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN,
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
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


    public function confirmOfflineRecharge(int $chargeOrderId): bool
    {
        DB::beginTransaction();
        try {
            $chargeOrder = ChargeOrder::find($chargeOrderId);

            if (!$chargeOrder) {
                throw new LogicException(Helper::trans('offline-recharge.order-not-found'));
            }

            if ($chargeOrder->pay_state !== 'draft') {
                throw new LogicException(Helper::trans('offline-recharge.order-state-error'));
            }

            if ($chargeOrder->creator_id != Auth::id()) {
                throw new LogicException(Helper::trans('offline-recharge.order-creator-error'));
            }

            $chargeOrder->update([
                'pay_state' => 'pending'
            ]);

            DB::commit();
            return true;
        } catch (LogicException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new LogicException(Helper::trans('offline-recharge.order-confirm-failed') . ': ' . $e->getMessage());
        }
    }

    public function revertOfflineRecharge(int $chargeOrderId): bool
    {
        DB::beginTransaction();
        try {
            $chargeOrder = ChargeOrder::findOrFail($chargeOrderId);

            if ($chargeOrder->pay_state !== 'pending') {
                throw new LogicException(Helper::trans('offline-recharge.order-state-error'));
            }

            if ($chargeOrder->creator_id != Auth::id()) {
                throw new LogicException(Helper::trans('offline-recharge.order-creator-error'));
            }

            $chargeOrder->update([
                'pay_state' => 'draft'
            ]);

            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new LogicException(Helper::trans('offline-recharge.order-revert-failed') . ': ' . $e->getMessage());
        }
    }
}

<?php

namespace App\Services\Business\Recharge;

use App\BankAccount;
use App\ChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\External\ExchangeRate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OfflineRechargeManager
{
    public function submitOfflineRechargeApplication(array $data): ChargeOrder
    {
        DB::beginTransaction();
        try {
            $chargeOrder = $this->createOfflineRechargeOrder($data);

            DB::commit();
            Log::info('Offline recharge application submitted successfully', ['charge_order_id' => $chargeOrder->id]);

            return $chargeOrder;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Offline recharge application submission failed', ['error' => $e->getMessage(), 'data' => $data]);
            throw new LogicException(Helper::trans('offline-recharge.submit-failed') . ': ' . $e->getMessage());
        }
    }

    public function approveOfflineRecharge(int $chargeOrderId, $reviewerId, array $reviewData): bool
    {
        DB::beginTransaction();
        try {
            $exists = ChargeOrder::where('bank_transaction_no', $reviewData['bank_transaction_no'])
                ->count();
            if ($exists) {
                throw new LogicException(Helper::trans('offline-recharge.bank-transaction-unique'));
            }
            $chargeOrder = ChargeOrder::findOrFail($chargeOrderId);

            $sumAmount = bcadd($reviewData['service_fee_amount'], $reviewData['remittance_amount_credited'], 2);
            $compareResult = bccomp($sumAmount, $chargeOrder->amount, 2);

            if ($compareResult !== 0) {
                throw new LogicException(Helper::trans('offline-recharge.amount-not-equal'));
            }

            if ($chargeOrder->charge_type !== 'offline') {
                throw new LogicException(Helper::trans('offline-recharge.not-offline-order'));
            }

            if ($chargeOrder->pay_state !== 'pending') {
                throw new LogicException(Helper::trans('offline-recharge.status-not-reviewable'));
            }

            $chargeOrder->update([
                'pay_state' => 'paid',
                'reviewer_id' => $reviewerId,
                'review_time' => Carbon::now(),
                'bank_transaction_no' => $reviewData['bank_transaction_no'],
                'service_fee_amount' => $reviewData['service_fee_amount'],
                'remittance_amount_credited' => $reviewData['remittance_amount_credited'],
                'user_visible' => true, // 审核通过以后，用户可见
            ]);

            $chargeOrder->remittance_amount_credited = $reviewData['remittance_amount_credited'];

            $this->executeRechargeToUserBalance($chargeOrder);

            DB::commit();
            Log::info('Offline recharge approved', ['charge_order_id' => $chargeOrderId, 'reviewer_id' => $reviewerId]);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Offline recharge approval failed', [
                'charge_order_id' => $chargeOrderId,
                'reviewer_id' => $reviewerId,
                'error' => $e->getMessage()
            ]);
            throw new LogicException(Helper::trans('offline-recharge.approve-failed') . ': ' . $e->getMessage());
        }
    }

    public function rejectOfflineRecharge(int $chargeOrderId, $reviewerId, array $rejectReason): bool
    {
        DB::beginTransaction();
        try {
            $chargeOrder = ChargeOrder::findOrFail($chargeOrderId);

            if ($chargeOrder->charge_type !== 'offline') {
                throw new LogicException(Helper::trans('offline-recharge.not-offline-order'));
            }

            if ($chargeOrder->pay_state !== 'pending') {
                throw new LogicException(Helper::trans('offline-recharge.status-not-reviewable'));
            }

            $chargeOrder->update([
                'pay_state' => 'rejected',
                'reviewer_id' => $reviewerId,
                'review_time' => Carbon::now(),
                'review_comment' => $rejectReason['review_comment'],
                'review_image' => $rejectReason['review_image'] ?? ''
            ]);

            DB::commit();
            Log::info('Offline recharge rejected', [
                'charge_order_id' => $chargeOrderId,
                'reviewer_id' => $reviewerId,
                'reason' => $rejectReason
            ]);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Offline recharge rejection failed', [
                'charge_order_id' => $chargeOrderId,
                'reviewer_id' => $reviewerId,
                'error' => $e->getMessage()
            ]);
            throw new LogicException(Helper::trans('offline-recharge.reject-failed') . ': ' . $e->getMessage());
        }
    }

    public function getOfflineRechargeList(int $userId, array $filters = [], int $perPage = 15)
    {
        $query = ChargeOrder::where('user_id', $userId)
            ->where('charge_type', 'offline')
            ->orderBy('created_at', 'desc');

        if (isset($filters['pay_state'])) {
            $query->where('pay_state', $filters['pay_state']);
        }

        if (isset($filters['remittance_currency'])) {
            $query->where('remittance_currency', $filters['remittance_currency']);
        }

        if (isset($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        return $query->paginate($perPage);
    }

    public function getOfflineRechargeDetail(int $chargeOrderId, $userId): ChargeOrder
    {
        $chargeOrder = ChargeOrder::where('id', $chargeOrderId)
            ->where('creator_id', $userId)
            ->where('charge_type', 'offline')
            ->with(['reviewer'])
            ->firstOrFail();

        return $chargeOrder;
    }

    public function getBankAccountsByChannel(string $channel): ?BankAccount
    {
        return BankAccount::where('channel_name', $channel)
            ->where('is_active', true)
            ->first();
    }

    public function getAvailableBankChannels(): array
    {
        return BankAccount::where('is_active', true)
            ->pluck('channel_name')
            ->toArray();
    }


    protected function createOfflineRechargeOrder(array $data): ChargeOrder
    {
        $this->validateOfflineRechargeData($data);

        $businessCode = ChargeOrder::getChargeOrderId($data['user_id']);

        $chargeOrder = ChargeOrder::create([
            'user_id' => $data['user_id'],
            'creator_id' => $data['creator_id'],
            'creator_type' => $data['creator_type'],
            'user_visible' => $data['user_visible'] ?? true,
            'charge_order_id' => $businessCode,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'payment' => 'offline',
            'payment_id' => $businessCode,
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'remittance_date' => $data['remittance_date'],
            'remittance_channel' => $data['remittance_channel'],
            'remittance_currency' => $data['remittance_currency'],
            'payer_name' => $data['payer_name'],
            'payment_voucher' => $data['payment_voucher'] ?? null,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        return $chargeOrder;
    }

    public function updateOfflineRechargeOrder(array $data): ChargeOrder
    {
        $this->validateOfflineRechargeData($data);

        $chargeOrder = ChargeOrder::findOrFail($data['id']);

        if ($chargeOrder->pay_state != ChargeOrder::STATUS_DRAFT) {
            throw new logicException(trans('offline-recharge.order-state-error'));
        }

        if ($chargeOrder->creator_id != Auth::id()) {
            throw new logicException(trans('offline-recharge.order-creator-error'));
        }

        $update = [
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'remittance_date' => $data['remittance_date'],
            'remittance_channel' => $data['remittance_channel'],
            'remittance_currency' => $data['remittance_currency'],
            'payer_name' => $data['payer_name'],
            'payment_voucher' => $data['payment_voucher'] ?? null,
        ];

        if (isset($data['user_id']) && $data['user_id'] != $chargeOrder->user_id) {
            // 如果修改了客户ID，需要重新生成订单编号
            $businessCode = ChargeOrder::getChargeOrderId($data['user_id']);
            $update['user_id'] = $data['user_id'];
            $update['charge_order_id'] = $businessCode;
            $update['payment_id'] = $businessCode;
        }

        $chargeOrder->update($update);

        return $chargeOrder;
    }

    protected function validateOfflineRechargeData(array $data): void
    {
        $requiredFields = [
            'amount', 'currency', 'remittance_date',
            'remittance_channel', 'remittance_currency', 'payer_name'
        ];

        foreach ($requiredFields as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                throw new LogicException(Helper::trans('offline-recharge.missing-required-field', ['field' => $field]));
            }
        }

        if (!is_numeric($data['amount']) || $data['amount'] <= 0) {
            throw new LogicException(Helper::trans('offline-recharge.invalid-amount'));
        }

        $bankAccount = $this->getBankAccountsByChannel($data['remittance_channel']);
        if (!$bankAccount) {
            throw new LogicException(Helper::trans('offline-recharge.invalid-channel'));
        }

        $supportedCurrencies = $bankAccount->supported_currencies;
        if (!in_array($data['remittance_currency'], $supportedCurrencies)) {
            throw new LogicException(Helper::trans('offline-recharge.unsupported-currency'));
        }

        $remittanceDate = Carbon::parse($data['remittance_date']);
        if ($remittanceDate->isFuture()) {
            throw new LogicException(Helper::trans('offline-recharge.future-date-not-allowed'));
        }
    }

    protected function executeRechargeToUserBalance(ChargeOrder $chargeOrder): void
    {
        $exchangeRate = 1; // 默认汇率为1（相同币种）
        $actualDepositAmount = $chargeOrder->remittance_amount_credited; // 默认入账金额等于充值金额

        // 只有当汇款币种与入账币种不同时才需要获取汇率并计算转换金额
        if ($chargeOrder->remittance_currency !== $chargeOrder->currency) {
            // 获取从汇款币种到入账币种的汇率
            $exchangeRate = ExchangeRate::getRate($chargeOrder->currency);

            if (!$exchangeRate) {
                throw new LogicException(Helper::trans('offline-recharge.exchange-rate-unavailable', [
                    'from' => $chargeOrder->remittance_currency,
                    'to' => $chargeOrder->currency
                ]));
            }

            // 计算实际入账金额：汇款金额 ÷ 汇率 = 入账金额
            // 例如：1000 CNY ÷ 7.2 (CNY/USD汇率) = 138.89 USD
            $actualDepositAmount = Helper::roundUp($chargeOrder->remittance_amount_credited / $exchangeRate, 2);
        }

        // 设置汇率
        $chargeOrder->current_exchange_rate = $exchangeRate;

        // 设置支付时间
        /** @psalm-suppress ImplicitToStringCast */
        $chargeOrder->paid_at = Carbon::now();

        // 线下充值不需要服务费
        $chargeOrder->service_fee_rate = 0;
        $chargeOrder->actual_deposit_amount = $actualDepositAmount;

        // 调用 pay 方法处理余额更新
        $chargeOrder->pay('线下充值', false); // @codingStandardsIgnoreLine
        $chargeOrder->save();
    }
}

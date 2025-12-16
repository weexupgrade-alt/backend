<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\ChargeOrder;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;
use App\ChargeOrder;
use App\BankAccount;

class ChargeOrderHostWriter extends DefaultWriter
{
    protected function header(): array
    {
        // 仅作为示例，实际使用时由异步服务处理
        // @codingStandardsIgnoreStart
        return [
            '业务编码',
            '客户ID',
            '充值方式',
            '充值状态',
            '流水号',
            '充值金额',
            '充值时间',
            '汇款金额',
            '汇款日期',
            '付款人/公司',
            '收款渠道',
            '手续费',
            '开票状态',
            '发票类型',
            '创建人',
            '创建时间',
            '水单交易号',
            '审核时间',
            '审核结果',
            '审核备注',
            '电子邮箱',
            '发票备注',
        ];
    }

    protected function transform(): array
    {
        $bankAccounts = BankAccount::where('is_active', true)
            ->get()->groupBy('channel_name')->toArray();
        $res = [];
        foreach ($this->data as $item) {
            $bankInfo = null;
            if (isset($bankAccounts[$item->remittance_channel])) {
                $bankInfo = json_decode($bankAccounts[$item->remittance_channel][0]['account_info'], true);
            }
            $res[] = [
                $item->charge_order_id,
                $item->user_id,
                $item->humanChargeType(),
                $item->humanState(),
                $item->statement_id,
                $item->deposit_amount,
                (string)$item->paid_at,
                $item->remittance_amount,
                $item->remittance_date ? $item->remittance_date->format('Y-m-d') : '',
                $item->payer_name,
                $bankInfo ? $bankInfo['bank_name'] : '',
                $item->service_fee,
                $item->invoice ? $item->invoice->humanState() : '',
                $item->invoice ? $item->invoice->humanType() : '',
                $item->creator ? $item->creator->username : '',
                (string)$item->created_at,
                $item->bank_transaction_no,
                (string)$item->review_time,
                $item->review_time ? $item->humanState() : '',
                $item->review_comment,
                $item->invoice ? $item->invoice->email : '',
                $item->invoice ? $item->invoice->review_comment : '',
            ];
        }
        return $res;
    }
}

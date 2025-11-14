<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Financial;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;
use App\Models\FinancialTransaction;

class FinancialTransactionWriter extends DefaultWriter
{
    protected function header(): array
    {
        // 仅作为示例，实际使用时由异步服务处理
        // @codingStandardsIgnoreStart
        return [
            '业务编码',
            '状态',
            '流水号',
            '客户ID',
            '业务类型',
            '币种',
            '金额',
            '交易时间',
            '失效日期',
            '备注',
            '创建人',
            '创建时间',
            '审核人',
            '审核时间',
            '审核备注',
        ];
    }

    protected function transform(): array
    {
        $res = [];
        foreach ($this->data as $item) {
            $res[] = [
                $item->transactionId,
                $item->humanState(),
                $item->statementId,
                $item->user_id,
                $item->humanType(),
                $item->currency,
                $item->amount,
                $item->reviewed_at,
                $item->charged_at,
                $item->remark,
                $item->adminUser?->username,
                $item->created_at->format('Y-m-d H:i:s'),
                $item->reviewAdminUser?->username,
                $item->reviewed_at,
                $item->review_reason,
            ];
        }
        return $res;
    }
}

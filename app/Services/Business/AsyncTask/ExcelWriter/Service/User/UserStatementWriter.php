<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\User;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class UserStatementWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '流水号',
            '客户ID',
            '入账金额',
            '出账金额',
            '服务费',
            '处理费',
            '包材费',
            '燃油费',
            '运费',
            '交易前余额',
            '交易后余额',
            '备注',
            '订单ID',
            '交易时间',
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            $res[] = [
                $item->statementId,
                $item->user_id,
                $item->in,
                $item->out,
                $item->getDetailPrice('服务费'),
                $item->getDetailPrice('处理费'),
                $item->getDetailPrice('包材费'),
                $item->getDetailPrice('燃油费'),
                $item->getDetailPrice('运费'),
                $item->beforeAmount,
                $item->afterAmount,
                $item->remark,
                $item->order_id,
                $item->created_at,
            ];
        }

        return $res;
    }
}

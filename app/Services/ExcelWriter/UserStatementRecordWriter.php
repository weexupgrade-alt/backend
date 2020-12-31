<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class UserStatementRecordWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            'ID',
            trans('user-statements.deposit-amount'),
            trans('user-statements.checkout-amount'),
            trans('user-statements.basic-shipping-amount'),
            trans('user-statements.fuel-charge'),
            trans('user-statements.processing-charge'),
            trans('user-statements.packing-charge'),
            'Tracking Number',
            '姓名',
            '州',
            '城市',
            '邮编',
            '地址1',
            '地址2',
            '联系方式',
            '重量',
            'SKU',
            trans('user-statements.balance-before-transaction'),
            trans('user-statements.balance-after-transaction'),
            __('备注'),
            trans('user-statements.order-id'),
            trans('user-statements.date-range'),
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            $res[] = [
                $item->statementId,
                $item->in,
                $item->out,
                $item->basic_shipping_amount,
                $item->fuel_charge,
                $item->processing_charge,
                $item->packing_charge,
                $item->tracking_no,
                $item->contact_name,
                $item->state,
                $item->city,
                $item->postal_code,
                $item->street1,
                $item->street2,
                $item->phone,
                $item->weight,
                $item->SKU,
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

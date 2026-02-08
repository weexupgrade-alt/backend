<?php

namespace App\Services\Business\ReturnOrder\QueryStockTake\Validator;

use App\Helper;

class ReturnOrderQueryStockTakeValidate
{
    public static function rules($data): array
    {
        return [
            'queryOrderId1' => [
                'required',
                'string'
            ],
            'queryOrderId2' => [
                'nullable',
                'string'
            ],
            'commit'        => [
                'nullable',
                'string'
            ],
        ];
    }

    public static function messages($data): array
    {
        return [
            'queryOrderId1.required' => Helper::trans('return-order.query_stock_take.validation.queryOrderId1-required'),
            'queryOrderId1.string'   => Helper::trans('return-order.query_stock_take.validation.queryOrderId1-string'),
            'queryOrderId2.string'   => Helper::trans('return-order.query_stock_take.validation.queryOrderId2-string'),
            'commit.string'          => Helper::trans('return-order.query_stock_take.validation.commit-string'),
        ];
    }
}

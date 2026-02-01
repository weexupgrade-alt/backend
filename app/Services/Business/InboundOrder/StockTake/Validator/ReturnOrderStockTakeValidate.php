<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Validator\CommonValidator\CommonStockTakeValidate;
use Illuminate\Validation\Rule;

class ReturnOrderStockTakeValidate
{
    public static function rules(): array
    {
        return array_merge(
            CommonStockTakeValidate::sourceValidate()['rule'],
            CommonStockTakeValidate::commodityValidate()['rule'],
        );
    }

    public static function messages(): array
    {
        return array_merge(
            CommonStockTakeValidate::sourceValidate()['message'],
            CommonStockTakeValidate::commodityValidate()['message'],
        );
    }
}

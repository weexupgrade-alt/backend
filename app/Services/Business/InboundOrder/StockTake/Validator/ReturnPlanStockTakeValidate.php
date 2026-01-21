<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Validator\CommonValidator\CommonStockTakeValidate;
use Illuminate\Validation\Rule;

class ReturnPlanStockTakeValidate
{
    public static function rules(): array
    {
        return array_merge(
            CommonStockTakeValidate::commodityValidate()['rule'],
            [
                // 清点来源类型，根据 InboundOrderStocktake::getSourceList() 里面的内容选择对应的来源
                'source_type' => [
                    'required',
                    'string',
                    Rule::in(InboundOrderStocktake::getSourceList())
                ],
                // 异常货物 barcode
                'unExistBarcodes.*.barcode' => [
                    'required',
                    'string'
                ],
                // 异常货物数量
                'unExistBarcodes.*.count' => [
                    'required',
                    'integer',
                ],
            ]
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

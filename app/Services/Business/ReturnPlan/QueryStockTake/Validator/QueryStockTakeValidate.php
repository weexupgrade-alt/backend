<?php

namespace App\Services\Business\ReturnPlan\QueryStockTake\Validator;

use App\Helper;
use App\InboundOrderStocktake;
use Illuminate\Validation\Rule;

class QueryStockTakeValidate
{
    public static function rules($data): array
    {
        if (!empty($data['tracking'])) {
            return [
                'source_type' => self::getSourceTypeRules(),
                'tracking'    => ['required', 'string'],
            ];
        } else {
            return [
                'source_type' => self::getSourceTypeRules(),
                'source_id'   => ['required', 'numeric'],
                'order_id'    => ['nullable', 'string'],
            ];
        }
    }

    public static function messages($data): array
    {
        return [
            'source_type.required' => Helper::trans('return_plan.query_stock_take.validation.source_type-required'),
            'source_type.string'   => Helper::trans('return_plan.query_stock_take.validation.source_type-string'),
            'source_type.in'       => Helper::trans('return_plan.query_stock_take.validation.source_type-in'),
            'source_id.required'   => Helper::trans('return_plan.query_stock_take.validation.source_id-required'),
            'source_id.numeric'    => Helper::trans('return_plan.query_stock_take.validation.source_id-numeric'),
            'tracking.required'    => Helper::trans('return_plan.query_stock_take.validation.tracking-required'),
            'tracking.string'      => Helper::trans('return_plan.query_stock_take.validation.tracking-string'),
            'order_id.string'      => Helper::trans('return_plan.query_stock_take.validation.order_id-string'),
        ];
    }

    private static function getSourceTypeRules(): array
    {
        return ['required', 'string', Rule::in(InboundOrderStocktake::getSourceList())];
    }
}

<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Validator\CommonValidator\CommonStockTakeValidate;
use Illuminate\Validation\Rule;

class InboundTransportStockTakeValidate
{
    public static function rules(): array
    {
        $weightAndLengthRule = [
            'required',
            'numeric',
            'min:1',
            'max:999999'
        ];
        return array_merge(
            CommonStockTakeValidate::sourceValidate()['rule'],
            CommonStockTakeValidate::containerValidate()['rule'],
            [
                // 转运是按照箱子清点的，所以不需要传递商品信息
                'boxes' => [
                    'required',
                    'array',
                ],
                // 头程箱子对应的id
                'boxes.*.id' => [
                    'required',
                    'integer',
                ],
                'boxes.*.weight' => $weightAndLengthRule,
                'boxes.*.length' => $weightAndLengthRule,
                'boxes.*.width' => $weightAndLengthRule,
                'boxes.*.height' => $weightAndLengthRule,
            ]
        );
    }

    public static function messages(): array
    {
        return array_merge(
            CommonStockTakeValidate::sourceValidate()['message'],
            CommonStockTakeValidate::containerValidate()['message'],
            [
                'boxes.*.id.required' => Helper::trans('inbound-order.rules.box-id-required'),
                'boxes.*.numeric' => Helper::trans('inbound-order.rules.box-id-integer'),
                'boxes.*.weight.gt' => Helper::trans('warehouses-storage.stock-take.weight-gt'),
                'boxes.*.length.gt' => Helper::trans('warehouses-storage.stock-take.length-gt'),
                'boxes.*.width.gt' => Helper::trans('warehouses-storage.stock-take.width-gt'),
                'boxes.*.height.gt' => Helper::trans('warehouses-storage.stock-take.height-gt'),
                'boxes.*.weight.max' => Helper::trans('warehouses-storage.stock-take.weight-max'),
                'boxes.*.length.max' => Helper::trans('warehouses-storage.stock-take.length-max'),
                'boxes.*.width.max' => Helper::trans('warehouses-storage.stock-take.width-max'),
                'boxes.*.height.max' => Helper::trans('warehouses-storage.stock-take.height-max'),
                'boxes.required' => Helper::trans('warehouses-storage.stock-take.commodities-required'),
                'boxes.array' => Helper::trans('warehouses-storage.stock-take.commodities-array'),
            ]
        );
    }
}

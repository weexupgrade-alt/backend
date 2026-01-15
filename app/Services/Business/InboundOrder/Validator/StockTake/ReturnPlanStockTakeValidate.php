<?php

namespace App\Services\Business\InboundOrder\Validator\StockTake;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use Illuminate\Validation\Rule;

class ReturnPlanStockTakeValidate
{
    public function rules($data): array
    {
        $weightAndLengthRule = [
            'numeric',
            'gt:0',
            'max:999999',
        ];
        return [
            'source_type' => [
                'string',
                Rule::in(InboundOrderStocktake::getSourceList())
            ],
            // 退仓订单对应的tracking号
            'tracking' => [
                'required',
                'string',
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
            // 清点的商品数据
            'commodities' => [
                'required',
                'array',
            ],
            // 商品id
            'commodities.*.id' => [
                'required',
                'numeric',
            ],
            // 商品数量
            'commodities.*.count' => [
                'integer',
                'min:0',
                'max:100000'
            ],
            // 不合格数量
            'commodities.*.unqualified_count' => [
                'integer',
                'min:0',
            ],
            // 清点产品尺寸
            'commodities.*.weight' => $weightAndLengthRule,
            'commodities.*.length' => $weightAndLengthRule,
            'commodities.*.width' => $weightAndLengthRule,
            'commodities.*.height' => $weightAndLengthRule,
        ];
    }

    public function messages($data): array
    {
        return [
            'commodities.*.id.required' => Helper::trans('warehouses-storage.stock-take.commodity-id-required'),
            'commodities.*.id.numeric' => Helper::trans('warehouses-storage.stock-take.commodity-id-numeric'),
            'commodities.*.count.required' => Helper::trans('warehouses-storage.stock-take.commodity-count-required'),
            'commodities.*.count.integer' => Helper::trans('warehouses-storage.stock-take.commodity-count-numeric'),
            'commodities.*.unqualified_count.integer' => Helper::trans('warehouses-storage.stock-take.unqualified-count-numeric'),
            'commodities.*.unqualified_count.min' => Helper::trans('warehouses-storage.stock-take.unqualified-count-min'),
            'commodities.*.count.min' => Helper::trans('warehouses-storage.stock-take.commodity-count-min'),
            'commodities.*.count.max' => Helper::trans('warehouses-storage.stock-take.commodity-count-max'),
            'commodities.*.weight.gt' => Helper::trans('warehouses-storage.stock-take.weight-gt'),
            'commodities.*.length.gt' => Helper::trans('warehouses-storage.stock-take.length-gt'),
            'commodities.*.width.gt' => Helper::trans('warehouses-storage.stock-take.width-gt'),
            'commodities.*.height.gt' => Helper::trans('warehouses-storage.stock-take.height-gt'),
            'commodities.*.weight.max' => Helper::trans('warehouses-storage.stock-take.weight-max'),
            'commodities.*.length.max' => Helper::trans('warehouses-storage.stock-take.length-max'),
            'commodities.*.width.max' => Helper::trans('warehouses-storage.stock-take.width-max'),
            'commodities.*.height.max' => Helper::trans('warehouses-storage.stock-take.height-max'),
            'commodities.required' => Helper::trans('warehouses-storage.stock-take.commodities-required'),
            'commodities.array' => Helper::trans('warehouses-storage.stock-take.commodities-array'),
        ];
    }
}

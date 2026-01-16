<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use Illuminate\Validation\Rule;

class InboundStockTakeValidate
{
    public static function rules(): array
    {
        $weightAndLengthRule = [
            'numeric',
            'gt:0',
            'max:999999',
        ];

        return [
            // 来源类型，头程非转运填写：app/InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
            'source_type' => [
                'required',
                'string',
                Rule::in(InboundOrderStocktake::getSourceList())
            ],
            // 头程订单id
            'source_id' => [
                'required',
                'numeric',
            ],
            // 货箱规格，20GP，40GP，40HQ，45HQ， 没有则不填
            'container_standard' => [
                'string',
            ],
            // 是否有当场卸柜费
            'has_live_unloading_charge' => [
                'bool',
            ],
            // 整柜装载类型，分为：落地柜/地板散装，打板柜/托盘整装
            'loadType' => [
                'nullable',
                'string',
                Rule::in([
                    InboundOrder::LOAD_TYPE_FLOOR,
                    InboundOrder::LOAD_TYPE_PALLET
                ]),
            ],
            // 清点产品相关, 非转运头程是按照商品清点的， 转运头程是按照箱子来清点的。
            'commodities' => [
                'required',
                'array',
            ],
            // 商品id
            'commodities.*.id' => [
                'required',
                'numeric',
            ],
            // 清点的产品数量
            'commodities.*.count' => [
                'integer',
                'min:0',
                'max:100000'
            ],
            // 清点不合格数量
            'commodities.*.unqualified_count' => [
                'integer',
                'min:0',
            ],
            'commodities.*.weight' => $weightAndLengthRule,
            'commodities.*.length' => $weightAndLengthRule,
            'commodities.*.width' => $weightAndLengthRule,
            'commodities.*.height' => $weightAndLengthRule,
        ];
    }

    public static function messages(): array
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
            'loadType.in' => Helper::trans('warehouses-storage.stock-take.load-type-invalid'),
        ];
    }
}

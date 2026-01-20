<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use Illuminate\Validation\Rule;

class InboundTransportStockTakeValidate
{
    public static function rules($data): array
    {
        $weightAndLengthRule = [
            'required',
            'numeric',
            'min:1',
            'max:999999'
        ];
        return [
            // 来源类型， 转运头程固定填写： app/InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT
            'source_type' => [
                'required',
                'string',
                Rule::in(InboundOrderStocktake::getSourceList())
            ],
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
        ];
    }

    public static function messages($data): array
    {
        return [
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
        ];
    }
}

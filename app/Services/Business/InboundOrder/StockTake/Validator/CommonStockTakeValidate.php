<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use Illuminate\Validation\Rule;

class CommonStockTakeValidate
{
    public static function rules($data): array
    {
        $sourceType = $data['source_type'] ?? null;
        $rules['source_type'] = [
            'required',
            'string',
            Rule::in(InboundOrderStocktake::getSourceList())
        ];

        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN) {
            $rules['tracking'] = [
                'required',
                'string',
            ];
            $rules['unExistBarcodes.*.barcode'] = [
                'required',
                'string'
            ];
            $rules['unExistBarcodes.*.count'] = [
                'required',
                'integer',
            ];
        } else {
            $rules['source_id'] = [
                'required',
                'numeric',
            ];
            $rules['container_standard'] = [
                'string',
            ];
            $rules['has_live_unloading_charge'] = [
                'bool',
            ];
            $rules['loadType'] = [
                'nullable',
                'string',
                Rule::in([
                    InboundOrder::LOAD_TYPE_FLOOR,
                    InboundOrder::LOAD_TYPE_PALLET
                ]),
            ];
        }
        // 转运是按照箱子清点的，所以不需要传递商品信息
        if ($sourceType == InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT) {
            $rules['boxes'] = [
                'required',
                'array',
            ];
            $rules['boxes.*.id'] = [
                'required',
                'integer',
            ];
            $weightAndLenghtRule = [
                'required',
                'numeric',
                'min:1',
                'max:999999'
            ];
            $rules['boxes.*.weight'] = $weightAndLenghtRule;
            $rules['boxes.*.length'] = $weightAndLenghtRule;
            $rules['boxes.*.width'] = $weightAndLenghtRule;
            $rules['boxes.*.height'] = $weightAndLenghtRule;
        } else { // 除了转运，其他是按照商品清点的
            $rules['commodities'] = [
                'required',
                'array',
            ];
            $rules['commodities.*.id'] = [
                'required',
                'numeric',
            ];
            $rules['commodities.*.unqualified_count'] = [
                'integer',
                'min:0',
            ];
            $rules['commodities.*.count'] = [
//                'required',
                'integer',
                'min:0',
                'max:100000'
            ];
            $weightAndLenghtRule = [
                'numeric',
                'gt:0',
                'max:999999',
            ];
            $rules['commodities.*.weight'] = $weightAndLenghtRule;
            $rules['commodities.*.length'] = $weightAndLenghtRule;
            $rules['commodities.*.width'] = $weightAndLenghtRule;
            $rules['commodities.*.height'] = $weightAndLenghtRule;
        }
        return $rules;
    }

    public static function messages($data): array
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

<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Validator\CommonValidator\CommonStockTakeValidate;
use Illuminate\Validation\Rule;

class InboundStockTakeValidate
{
    public static function rules(): array
    {
        return array_merge(
            CommonStockTakeValidate::sourceValidate()['rule'],
            CommonStockTakeValidate::commodityValidate()['rule'],
            [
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
            ]
        );
    }

    public static function messages(): array
    {
        return array_merge(
            CommonStockTakeValidate::sourceValidate()['message'],
            CommonStockTakeValidate::commodityValidate()['message'],
            [

                'loadType.in' => Helper::trans('warehouses-storage.stock-take.load-type-invalid'),
            ]
        );
    }
}

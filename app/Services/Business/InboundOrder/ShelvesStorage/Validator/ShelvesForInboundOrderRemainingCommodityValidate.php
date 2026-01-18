<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Validator;

use App\Commodity;
use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class ShelvesForInboundOrderRemainingCommodityValidate
{
    public static function rules(): array
    {
        $rules = [
            // 头程 ASN 编码
            'entryId' => [
                'required',
                'string'
            ],
            // 产品 barCode
            'barCode' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    // 查看一下产品是否存在
                    $commodity = Commodity::query()->where('barCode', $value)->first();
                    if (empty($commodity)) {
                        $fail(
                            Helper::trans('validation.commodity_not_exists', [
                                'barCode' => $value
                            ])
                        );
                    }
                }
            ],
        ];

        return array_merge(
            $rules,
            // warehouseId 对应仓库id
            GeneralParameterValidationParams::validateWarehouseIdBigRequired()['rule']
        );
    }

    public static function messages(): array
    {
        return [
            'entryId.required' => Helper::trans(
                'reservation.validation.custom.entryId.required'
            ),
            'barCode.required' => Helper::trans(
                'warehouse-entries.shelves-storage-info.barCode-required'
            )
        ];
    }
}

<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Rules\IntegerArraySnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'ids' => [
                'nullable',
                'string',
                'bail',
                new IntegerArraySnowflakeId('ids'),
            ],
            'queryState' => [
                'nullable',
                'string',
            ],
            'queryMultiOrderId' => [
                'nullable',
                'string',
            ],
            'queryChannel' => [
                'nullable',
                'string',
            ],
            'queryShopName' => [
                'nullable',
                'string',
            ],
            'queryIsMultiOrder' => [
                'nullable',
                'string',
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'queryRefNo' => [
                'nullable',
                'string',
            ],
            'queryTrackingStatus' => [
                'nullable',
                'string',
            ],
            'SKU' => [
                'nullable',
                'string',
            ],
            'isOutOfStock' => [
                'nullable',
                'string',
            ],
            'is_printed' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'isTransport' => [
                'numeric',
                'nullable'
            ]
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

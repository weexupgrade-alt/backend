<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Rules\IntegerArraySnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'exportExcel' => [
                'nullable',
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'ids' => [
                'nullable',
                'string',
                new IntegerArraySnowflakeId('ids'),
            ],
            'queryMultiOrderId' => [
                'nullable',
                'string',
            ],
            'currentState' => [
                'nullable',
                'string',
            ],
            'queryShopName' => [
                'nullable',
                'string',
            ],
            'queryChannel' => [
                'nullable',
                'string',
            ],
            'queryRefNo' => [
                'nullable',
                'string',
            ],
            'queryTrackingStatus' => [
                'nullable',
                'string',
            ],
            'queryIsMultiOrder' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryContactName' => [
                'nullable',
                'string',
            ],
            'SKU' => [
                'nullable',
                'string',
            ],
            'isOutOfStock' => [
                'numeric',
                'nullable'
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'isTransport' => [
                'numeric',
                'nullable'
            ]
        ];
        return array_merge($rules, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}

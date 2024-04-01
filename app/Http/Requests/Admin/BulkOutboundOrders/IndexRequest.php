<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\Rules\IntegerArray;
use App\Rules\IntegerArraySnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'ids' => [
                'nullable',
                'string',
                'bail',
                new IntegerArraySnowflakeId('ids'),
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'is_printed' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'custom_channel' => [
                'nullable',
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
            'multiOrderIdOrTrackingNo' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule'],
        );
    }
}

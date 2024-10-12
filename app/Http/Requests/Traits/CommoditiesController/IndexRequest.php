<?php

namespace App\Http\Requests\Traits\CommoditiesController;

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
            ],
            'barCode' => [
                'nullable',
                'string',
            ],
            'full' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'categoryId' => [
                'nullable',
                'integer',
            ],
            'name' => [
                'nullable',
                'string',
            ],
            'isEnabled' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'needStorage' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
        ];
        return array_merge($rules, GeneralParameterValidationParams::$validateWarehouseIdBig['rule']);
    }
}

<?php

namespace App\Http\Requests\Traits\CommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'ids' => [
                'array',
            ],
            'ids.*' => [
                'numeric',
                'min:1',
            ],
            'barCode' => [
                'nullable',
                'string',
            ],
            'full' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'categoryId' => [
                'numeric'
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
        return array_merge($rule, GeneralParameterValidationParams::$validateWarehouseIdBig['rule']);
    }
}

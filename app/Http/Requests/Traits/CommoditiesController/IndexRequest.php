<?php

namespace App\Http\Requests\Traits\CommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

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
                'boolean',
            ],
            'categoryId' => [
                'numeric'
            ],
            'name' => [
                'nullable',
                'string',
            ],
            'isEnabled' => [
                'boolean',
            ],
            'needStorage' => [
                'boolean'
            ],
            'exportExcel' => [
                'boolean'
            ],
        ];
        return array_merge($rule, GeneralParameterValidationParams::$validateWarehouseId['rule']);
    }

    public function messages(): array
    {
        return [
            'isEnabled.boolean' => '是否启用参数未正确传递',
            'needStorage.boolean' => '是否带库存查询参数未正确传递',
            'exportExcel.boolean' => '导出参数错误',
        ];
    }
}

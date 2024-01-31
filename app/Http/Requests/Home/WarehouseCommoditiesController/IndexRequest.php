<?php

namespace App\Http\Requests\Home\WarehouseCommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'barCode' => [
                'nullable',
                'string',
            ],
            'isEnabled' => [
                'boolean',
            ],
            'exportExcel' => [
                'boolean',
            ],
            'chineseName' => [
                'nullable',
                'string',
            ],
            'englishName' => [
                'nullable',
                'string',
            ],
            'orderBy' => [
                'nullable',
                'string',
            ],
            'orderDir' => [
                'nullable',
                'string',
            ],
        ];

        return array_merge($rule, GeneralParameterValidationParams::$validateWarehouseIdBig['rule']);
    }
}

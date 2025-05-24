<?php

namespace App\Http\Requests\Home\WarehouseCommoditiesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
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
                Rule::in(['asc','desc']),
            ],
        ];

        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }
}

<?php

namespace App\Http\Requests\Traits\AdminCommoditiesController;

use App\Rules\IntegerArraySnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'ids' => [
                'nullable',
                'string',
                new IntegerArraySnowflakeId('ids'),
            ],
            'barCode' => [
                'nullable',
                'string',
            ],
            'categoryId' => [
                'nullable',
                'integer'
            ],
            'name' => [
                'nullable',
                'string',
            ],
            'q' => [
                'nullable',
                'string',
            ],
            'isEnabled' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

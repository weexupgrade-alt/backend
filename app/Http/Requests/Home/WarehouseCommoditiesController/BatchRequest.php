<?php

namespace App\Http\Requests\Home\WarehouseCommoditiesController;

use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class BatchRequest extends Request
{
    public function rules(): array
    {
        $rule = [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ]
        ];
        return array_merge($rule, GeneralParameterValidationParams::validateWarehouseIdBig()['rule']);
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}

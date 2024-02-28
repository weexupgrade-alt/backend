<?php

namespace App\Http\Requests\Home\WarehouseCommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class BatchRequest extends FormRequest
{
    public function rules(): array
    {
        $rule = [
            'id' => [
                'required',
                'numeric',
                'min:1',
            ]
        ];
        return array_merge($rule, GeneralParameterValidationParams::$validateWarehouseIdBig['rule']);
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}

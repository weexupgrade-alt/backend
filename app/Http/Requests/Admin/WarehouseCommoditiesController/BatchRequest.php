<?php

namespace App\Http\Requests\Admin\WarehouseCommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class BatchRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'integer',
                'min:1'
            ]
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule'],
            GeneralParameterValidationParams::$validateUserIdBig['rule']
        );
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}

<?php

namespace App\Http\Requests\Traits\AdminCommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'integer',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
        );
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('commodity'),
        ]);
    }
}

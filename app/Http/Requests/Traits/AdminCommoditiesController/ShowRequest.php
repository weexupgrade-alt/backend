<?php

namespace App\Http\Requests\Traits\AdminCommoditiesController;

use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'nullable',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
            'bulk_id' => [
                'nullable',
                'integer'
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('commodity'),
            'bulk_id' => $this->route('bulk_commodity'),
        ]);
    }
}

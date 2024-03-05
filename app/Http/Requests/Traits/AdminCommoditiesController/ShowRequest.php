<?php

namespace App\Http\Requests\Traits\AdminCommoditiesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        $bulkId = $this->all();
        $rules = [
            'id' => [
                'nullable',
                'integer',
            ],
            'bulk_id' => [
                'nullable',
                'integer'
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
            'bulk_id' => $this->route('bulk_commodity'),
        ]);
    }
}

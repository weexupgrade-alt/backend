<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ApplyPackingMaterialRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'material_id' => [
                'required',
                'bail',
                'integer',
                'min:1',
            ],
        ];
        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}

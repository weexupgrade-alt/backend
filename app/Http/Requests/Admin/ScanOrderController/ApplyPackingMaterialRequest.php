<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class ApplyPackingMaterialRequest extends Request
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

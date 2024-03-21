<?php

namespace App\Http\Requests\Traits\PackingMaterialController;

use Illuminate\Foundation\Http\FormRequest;

class EditRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'packing_material' => [
                'required',
                'integer',
                'min:1',
            ]
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'packing_material' => $this->route('packing_material'),
        ]);
    }
}

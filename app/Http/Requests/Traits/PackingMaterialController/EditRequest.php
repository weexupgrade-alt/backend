<?php

namespace App\Http\Requests\Traits\PackingMaterialController;

use App\Http\Requests\Request;

class EditRequest extends Request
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

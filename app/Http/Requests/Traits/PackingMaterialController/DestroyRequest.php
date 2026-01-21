<?php

namespace App\Http\Requests\Traits\PackingMaterialController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class DestroyRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id')
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('packing_material'),
        ]);
    }
}

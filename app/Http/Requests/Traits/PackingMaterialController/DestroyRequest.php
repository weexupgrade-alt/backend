<?php

namespace App\Http\Requests\Traits\PackingMaterialController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class DestroyRequest extends FormRequest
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

<?php

namespace App\Http\Requests\Admin\WarehouseCommoditiesController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateContainerRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
            'maxcount' => [
                'required',
                'integer',
                'min:1',
                'bail',
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}

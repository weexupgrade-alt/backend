<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ChangeStateRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
            ],
            'event' => [
                'nullable',
                'string',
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

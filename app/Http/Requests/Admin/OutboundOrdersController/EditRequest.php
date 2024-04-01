<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class EditRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('outbound_order'),
        ]);
    }
}

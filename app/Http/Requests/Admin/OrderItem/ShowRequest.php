<?php

namespace App\Http\Requests\Admin\OrderItem;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class ShowRequest extends Request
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
            'id' => $this->route('order_item'),
        ]);
    }
}

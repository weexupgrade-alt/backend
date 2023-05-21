<?php

namespace App\Http\Requests\Admin\UserPanel;

use Illuminate\Foundation\Http\FormRequest;

class RestDiscountsTransferRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'discount_id' => [
                'required',
                'numeric',
            ],
            'key' => [
                'string',
            ],
        ];
    }
}

<?php

namespace App\Http\Requests\Admin\ShippingChannelsController;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'enabled_parameters' => [
                'required',
                'array',
                'min:1',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'enabled_parameters' => '已启用的参数',
        ];
    }
}

<?php

namespace App\Http\Requests\Admin\ShippingChannelsController;

use App\Helper;
use App\Http\Requests\Request;

class UpdateRequest extends Request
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
            'enabled_parameters' => Helper::trans('shipping-channels.update.enabled-parameters'),
        ];
    }
}

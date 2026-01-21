<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Http\Requests\Request;

class CheckInventoriesRequest extends Request
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'string'
            ],
        ];
    }
}

<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class BatchRevertRequest extends Request
{
    public function rules(): array
    {
        return [
            'ids'   => [
                'required',
                'array',
            ],
            'ids.*' => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
        ];
    }
}

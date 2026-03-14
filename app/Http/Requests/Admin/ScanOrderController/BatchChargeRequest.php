<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class BatchChargeRequest extends Request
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

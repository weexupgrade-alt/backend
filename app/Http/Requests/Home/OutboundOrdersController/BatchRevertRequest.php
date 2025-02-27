<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class BatchRevertRequest extends FormRequest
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

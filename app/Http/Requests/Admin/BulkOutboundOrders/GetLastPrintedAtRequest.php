<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\Rules\IntegerArray;
use App\Rules\IntegerArraySnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class GetLastPrintedAtRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'string',
                'bail',
                new IntegerArraySnowflakeId('ids'),
            ],
        ];
    }
}

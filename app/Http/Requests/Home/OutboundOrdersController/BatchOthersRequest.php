<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class BatchOthersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'others' => ['required', 'array'],
            'others.*.orderId'        => ['required', 'string'],
            'others.*.other_url' => ['required', 'string', 'max:255', 'regex:/\.pdf$/i'],
        ];
    }
}

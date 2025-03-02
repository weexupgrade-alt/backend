<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class BatchPickingSlipsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'slips' => ['required', 'array'],
            'slips.*.tracking'        => ['nullable', 'regex:/^[a-zA-Z0-9]+$/'],
            'slips.*.packing_slip_url' => ['required', 'string', 'max:255'],
        ];
    }
}

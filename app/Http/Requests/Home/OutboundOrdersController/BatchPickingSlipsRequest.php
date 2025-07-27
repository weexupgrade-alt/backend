<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class BatchPickingSlipsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'PackingSlips' => ['required', 'array'],
            'PackingSlips.*.tracking'        => ['nullable', 'regex:/^[a-zA-Z0-9]+$/'],
            'PackingSlips.*.packing_slip_url' => ['required', 'string', 'max:255'],
        ];
    }
}

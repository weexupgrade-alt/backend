<?php

namespace App\Http\Requests\Home\OutboundOrderDeliveryBoxesController;

use Illuminate\Foundation\Http\FormRequest;

class BatchLabelsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'labels'                   => ['required', 'array'],
            'labels.*.tracking'        => ['nullable', 'regex:/^[a-zA-Z0-9]+$/'],
            'labels.*.label_image_url' => ['required', 'string', 'max:255'],
        ];
    }
}

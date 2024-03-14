<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1'
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('batch_outbound_order')
        ]);
    }
}

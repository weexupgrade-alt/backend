<?php

namespace App\Http\Requests\Home\OutboundOrderDeliveriesController;

use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSlipRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'shipping_channel_key' => [
                'nullable',
                'string',
                'max:255',
            ],
            'packing_slip_url' => [
                'nullable',
                'string',
                'max:255',
            ],
            'bill_of_landing' => [
                'nullable',
                'string',
                'max:255',
            ],
            'custom_channel' => [
                'required',
                'integer',
                'in:0,1',
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}

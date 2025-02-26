<?php

namespace App\Http\Requests\Home\OutboundOrderDeliveriesController;

use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class AddressSaveRequest extends FormRequest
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
            'company_name' => [
                'nullable',
                'string',
                'max:255',
            ],
            'country' => [
                'nullable',
                'string',
                'max:255',
            ],
            'state' => [
                'nullable',
                'string',
                'max:255',
            ],
            'street1' => [
                'nullable',
                'string',
                'max:255',
            ],
            'street2' => [
                'nullable',
                'string',
                'max:255',
            ],
            'street3' => [
                'nullable',
                'string',
                'max:255',
            ],
            'postal_code' => [
                'nullable',
                'string',
                'max:255',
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

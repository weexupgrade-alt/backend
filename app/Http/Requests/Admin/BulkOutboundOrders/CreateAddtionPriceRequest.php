<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class CreateAddtionPriceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                'bail',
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

<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use Illuminate\Foundation\Http\FormRequest;

class GetBoxPageDataRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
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

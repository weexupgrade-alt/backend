<?php

namespace App\Http\Requests\Api\V2\BulkOutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerLabelRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'formData.reference_1' => [
                'string',
                'max:64',
            ],
            'box.tracking_no' => [
                'nullable',
                'regex:/^[a-zA-Z0-9]+$/',
            ],
            'boxes.*.tracking_no' => [
                'nullable',
                'regex:/^[a-zA-Z0-9]+$/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'box.tracking_no.regex' => '跟踪号只能是数字或字母的组合',
            'boxes.*.tracking_no.regex' => '跟踪号只能是数字或字母的组合',
        ];
    }
}

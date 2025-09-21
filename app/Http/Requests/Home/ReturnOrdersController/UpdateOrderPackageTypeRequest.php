<?php

namespace App\Http\Requests\Home\ReturnOrdersController;

use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderPackageTypeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'array',
            ],
            'ids.*' => [
                'integer',
                new SnowflakeId('id')
            ],
            'packageType' => [
                'nullable',
                Rule::in([
                    OutboundOrder::PACKAGE_TYPE_CUSTOM,
                    OutboundOrder::PACKAGE_TYPE_PLASTIC,
                    OutboundOrder::PACKAGE_TYPE_BUBBLE,
                    OutboundOrder::PACKAGE_TYPE_BOX,
                    OutboundOrder::PACKAGE_TYPE_NULL,
                    "null"
                ]),
            ],
        ];
    }
}

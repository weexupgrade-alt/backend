<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
               'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
                function ($attribute, $value, $fail) {
                    $order = BulkOutboundOrder::query()->find($value);
                    if (!$order) {
                        throw new LogicException("Order not found.");
                    }
                    $this->offsetSet('order', $order);
                },
            ],
            'tray_count' => [
                'string',
            ]
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('outbound_order'),
        ]);
    }
}

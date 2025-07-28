<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class PrintPickListRequest extends FormRequest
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
                function ($attribute, $value, $fail) {
                    if (!$order = OutboundOrder::query()->find($value)) {
                        return $fail(Helper::trans('bulk-outbound-orders.print-pick-list.order-not-exist'));
                    }
                    $this->offsetSet('order', $order);
                }
            ],
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}

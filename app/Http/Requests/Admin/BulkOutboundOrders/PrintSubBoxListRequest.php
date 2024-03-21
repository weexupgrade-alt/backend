<?php

namespace App\Http\Requests\Admin\BulkOutboundOrders;

use App\BulkOutboundOrder;
use Illuminate\Foundation\Http\FormRequest;

class PrintSubBoxListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                function ($attribute, $value, $fail) {
                    if (!$order = BulkOutboundOrder::query()->find($value)) {
                        return $fail('对应订单不存在');
                    }
                    $this->offsetSet('order', $order);
                }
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

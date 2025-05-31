<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\OutboundOrderPickingBatch;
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
                'bail',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$order = OutboundOrderPickingBatch::query()->find($value)) {
                        return $fail(Helper::trans('batch-outbound-orders.print-pick-list.not-exist'));
                    }
                    $this->offsetSet('order', $order);
                }
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}

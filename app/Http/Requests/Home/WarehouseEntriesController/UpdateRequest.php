<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\InboundOrder;
use App\Rules\SnowflakeId;

class UpdateRequest extends StoreRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        $rules['id'] = [
            'bail',
            'required',
            'integer',
            'min:1',
            new SnowflakeId('id'),
            function ($attribute, $value, $fail) {
                if (!$inboundOrder = InboundOrder::query()->find($value)) {
                    return $fail('订单不存在，请核对');
                }

                /** @psalm-suppress UndefinedMagicPropertyFetch */
                if ($inboundOrder->state != InboundOrder::STATE_DRAFT) {
                    return $fail('订单非草稿状态，请核对');
                }

                $this->offsetSet('inboundOrder', $inboundOrder);
            },
        ];

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('warehouse_entry'),
        ]);
    }
}

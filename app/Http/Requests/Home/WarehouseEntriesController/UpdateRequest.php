<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\Helper;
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
                    return $fail(Helper::trans('warehouse-entries.update.not-exist'));
                }

                /** @psalm-suppress UndefinedMagicPropertyFetch */
                if ($inboundOrder->state != InboundOrder::STATE_DRAFT) {
                    return $fail(Helper::trans('warehouse-entries.update.not-draft'));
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

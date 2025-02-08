<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class DestoryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$inboundOrder = InboundOrder::query()->find($value)) {
                        return $fail('订单不存在，请核对');
                    }

                    $this->offsetSet('inboundOrder', $inboundOrder);
                },
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('warehouse_entry'),
        ]);
    }
}

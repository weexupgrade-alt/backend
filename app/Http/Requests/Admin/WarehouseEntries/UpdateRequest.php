<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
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
                        return $fail(Helper::trans('warehouse-entries.update.not-exist'));
                    }

                    // 只有在清点之前，才可以修改 转运属性
                    if ($this->exists('data.is_transport')) {
                        $existStockTake = InboundOrderStocktake::query()->where('source_id', $value)->exists();
                        if ($existStockTake) {
                            return $fail(Helper::trans('warehouse-entries.update.stocktake-started'));
                        }
                    }

                    $this->offsetSet('inboundOrder', $inboundOrder);
                },
            ],
            'data.is_transport' => 'nullable|boolean',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('warehouse_entry'),
        ]);
    }
}

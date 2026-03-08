<?php

namespace App\Services\Business\InboundOrder\Update\Validator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Rules\SnowflakeId;

class AdminUpdateValidate
{
    public static function rules($data): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) use ($data) {
                    if (!$inboundOrder = InboundOrder::query()->find($value)) {
                        return $fail(Helper::trans('warehouse-entries.update.not-exist'));
                    }

                    // 只有在清点之前，才可以修改 转运属性
                    if (isset($data['is_transport'])) {
                        $existStockTake = InboundOrderStocktake::query()->where('source_id', $value)->exists();
                        if ($existStockTake) {
                            return $fail(Helper::trans('warehouse-entries.update.stocktake-started'));
                        }
                    }
                },
            ],
            'data.is_transport' => 'nullable|boolean',
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}

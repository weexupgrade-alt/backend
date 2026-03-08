<?php

namespace App\Services\Business\InboundOrder\PutAway\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\StorageManager;

class PdaPutAwayValidate
{
    public static function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
                function ($attribute, $value, $fail) {
                    $entry = InboundOrder::query()->find($value);
                    if (!$entry) {
                        return $fail(Helper::trans('admin-warehouse-entries.count-detail.not-found'));
                    }
                }
            ],
            'nowQueryTime' => [
                'required',
            ],
        ];

        return array_merge(
            $rules,
            StorageManager::validateShelvesArray()
        );
    }

    public static function messages(): array
    {
        return StorageManager::validateShelvesErrorMessageArray();
    }
}

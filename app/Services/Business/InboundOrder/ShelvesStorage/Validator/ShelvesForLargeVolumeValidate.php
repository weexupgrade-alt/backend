<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Validator;

use App\Helper;
use App\Rules\SnowflakeId;

class ShelvesForLargeVolumeValidate
{
    public static function rules(): array
    {
        return [
            // 清点ID
            'stocktake_id' => [
                'required',
                new SnowflakeId('stocktake_id')
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'stocktake_id.required' => Helper::trans('warehouse-entries.shelves-storage-info.key-params-missing')
        ];
    }
}

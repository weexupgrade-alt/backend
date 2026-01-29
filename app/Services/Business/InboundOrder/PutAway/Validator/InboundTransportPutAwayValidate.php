<?php

namespace App\Services\Business\InboundOrder\PutAway\Validator;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\StorageManager;

class InboundTransportPutAwayValidate
{
    public static function rules(): array
    {
        return array_merge(
            // 转运上架，主要参数
            StorageManager::validateTransportShelvesArray(),
            [
                // 头程上架对应的 头程入库单id
                'id' => [
                    'required',
                    new SnowflakeId('entryId'),
                ]
            ]
        );
    }

    public static function messages(): array
    {
        return array_merge(
            StorageManager::validateShelvesErrorMessageArray(),
            [
                'shelves_data.*.box_id.required' => Helper::trans(
                    'admin-warehouse-entries.do-put-away.transport-box-required'
                ),
            ]
        );
    }
}

<?php

namespace App\Services\Business\InboundOrder\PutAway\Validator;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\StorageManager;

class InboundPutAwayValidate
{
    public static function rules(): array
    {
        return array_merge(
            // shelves_data 是上架数据主体，
            StorageManager::validateShelvesArray(),
            [
                // 头程上架对应的 清点单id
                'shelves_data.*.stocktake_item_id' => [
                    'required',
                    'bail',
                    new SnowflakeId(Helper::trans('admin-warehouse-entries.snowflake-id.stocktake-detail')),
                ],
                'stocktake_id' => [
                    'required',
                    'bail',
                    new SnowflakeId('stocktakeId')
                ],
                // 头程上架对应的 头程入库单id
                'id' => [
                    'required',
                    'bail',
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
                'shelves_data.*.stocktake_item_id.required' => Helper::trans(
                    'admin-warehouse-entries.do-put-away.stocktake-item-required'
                ),
                'stocktake_id.required' => Helper::trans(
                    'admin-warehouse-entries.do-put-away.stocktake-missing'
                )
            ]
        );
    }
}

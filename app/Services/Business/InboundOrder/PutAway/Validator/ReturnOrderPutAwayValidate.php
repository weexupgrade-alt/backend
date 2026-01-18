<?php

namespace App\Services\Business\InboundOrder\PutAway\Validator;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\StorageManager;

class ReturnOrderPutAwayValidate
{
    public static function rules(): array
    {
        return array_merge(
        // 退件订单上架 主要参数
            StorageManager::validateShelvesArray(),
            [
                'shelves_data' => [
                    'required',
                    'bail',
                    'array',
                ],
                'stocktake_id' => [
                    'required',
                    'bail',
                    new SnowflakeId('stocktakeId'),
                ],
                'item_id' => [
                    'required',
                    'bail',
                    new SnowflakeId('itemId')
                ],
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
                ),
                'item_id.required' => Helper::trans(
                    'order-items.put-away-shelves.invalid-item-id'
                ),
            ]
        );
    }
}

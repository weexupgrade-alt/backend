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
                // 上架对应的请点单id
                'stocktake_id' => [
                    'required',
                    'bail',
                    new SnowflakeId('stocktakeId'),
                ],
                // 退件上架 特有的需要传递 order_item 内的数据id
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

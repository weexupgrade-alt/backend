<?php

namespace App\Services\Business\InboundOrder\PutAway\Validator;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\StorageManager;

class ReturnPlanBatchPutAwayValidate
{
    public static function rules(): array
    {
        return array_merge(
        // 退仓上架主体参数
            StorageManager::validateShelvesArray(),
            [
                // 批量退仓上架对应的清点单id，此id 可以使用逗号分割
                'stocktake_id' => [
                    'required',
                    'bail',
                    new SnowflakeId('stocktakeId'),
                ],
            ]
        );
    }

    public static function messages(): array
    {
        return array_merge(
            StorageManager::validateShelvesErrorMessageArray(),
            [
                'stocktake_id.required' => Helper::trans(
                    'admin-warehouse-entries.do-put-away.stocktake-missing'
                ),
            ]
        );
    }
}

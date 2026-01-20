<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Validator;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Validation\Rule;

class ShelvesForStockTakeValidate
{
    public static function rules(): array
    {
        $rules = [
            // 对应的请点单 ID
            'stocktake_id' => [
                'required',
                new SnowflakeId('stocktake_id')
            ],
            /**
             * 是否多个清点id批量获取清点结果
             * 此参数适合多个清点单同时上架，同时拿取所有清点单内的产品，同时进行推荐储位的计算
             * * 如果此参数为true， 则 stocktake_id 参数 可以使用 逗号 分割多个清点单id。
             */
            'is_batch_stocktake' => [
                'nullable',
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
        ];
        return array_merge(
            $rules,
            // warehouse_id 需要推荐储位的仓库ID
            GeneralParameterValidationParams::validateWarehouseId()['rules'],
        );
    }

    public static function messages(): array
    {
        $message = [
            'stocktake_id.required' => Helper::trans('warehouse-entries.shelves-storage-info.stocktake-required'),
        ];
        return array_merge(
            $message,
            GeneralParameterValidationParams::validateWarehouseId()['messages'],
        );
    }
}

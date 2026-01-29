<?php

namespace App\Services\Business\InboundOrder\ShelvesStorage\Validator;

use App\Commodity;
use App\Helper;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Validation\Rule;

class ShelvesForCommodityValidate
{
    public static function rules(): array
    {
        $rules = [
            // 需要推荐储位的商品条码
            'barCode' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (
                        ! Commodity::query()->where('barCode', $value)->exists()
                    ) {
                        $fail(Helper::trans('warehouse-entries.shelves-storage-info.commodity-not-exists'));
                    }
                }
            ],
            // 需要推荐储位的产品数量
            'count' => [
                'required',
                'numeric',
                'min:1',
                'max:100000'
            ],
            /**
             * 推荐的来源，是什么场景来拿取储位推荐的，
             * 单独产品推荐，一般是：
             * ShelvesManager::SOURCE_TYPE_WAREHOUSE_SCATTERED 零星上架产品储位推荐
             * 或者 ShelvesManager::SOURCE_TYPE_WAREHOUSE_COMMODITY 单独产品储位推荐
             */
            'source_type' => [
                'string',
                Rule::in(ShelvesManager::getSourceTypeList())
            ],
        ];
        return array_merge(
            $rules,
            // warehouse_id 需要推荐储位的仓库ID
            GeneralParameterValidationParams::validateWarehouseId()['rule']
        );
    }

    public static function messages(): array
    {
        $message = [
            'barCode.required' => Helper::trans('warehouse-entries.shelves-storage-info.barCode-required'),
            'count.required' => Helper::trans('warehouse-entries.shelves-storage-info.count-required'),
            'count.numeric' => Helper::trans('warehouse-entries.shelves-storage-info.count-numeric'),
            'count.min' => Helper::trans('warehouse-entries.shelves-storage-info.count-min'),
            'count.max' => Helper::trans('warehouse-entries.shelves-storage-info.count-max'),
        ];
        return array_merge(
            $message,
            GeneralParameterValidationParams::validateWarehouseId()['message']
        );
    }
}

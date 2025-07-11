<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Helper;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShelvesStorageInfoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // 清点ID
            'stocktake_id' => [
                'nullable',
            ],
            // 零星上架数量
            'count' => [
                'numeric',
                'min:1',
                'max:100000'
            ],
            // 零星上架商品条码
            'barCode' => [
                'string',
            ],
            // 零星上架仓库ID
            'warehouse_id' => [
                'integer',
            ],
            'source_type' => [
                'string',
                Rule::in(ShelvesManager::getSourceTypeList())
            ],
            'source_id' => [
                'numeric',
            ],
            // 是否多个清点id批量获取清点结果
            'is_batch_stocktake' => [
                'nullable',
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'count.required' => Helper::trans('warehouse-entries.shelves-storage-info.count-required'),
            'count.numeric' => Helper::trans('warehouse-entries.shelves-storage-info.count-numeric'),
            'count.min' => Helper::trans('warehouse-entries.shelves-storage-info.count-min'),
            'count.max' => Helper::trans('warehouse-entries.shelves-storage-info.count-max'),
        ];
    }
}

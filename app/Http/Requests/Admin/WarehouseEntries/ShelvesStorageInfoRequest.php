<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Warehouse;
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
            'count.required' => '商品数量必须填写',
            'count.numeric' => '商品数量格式错误，请填写数字',
            'count.min' => '上架商品数量必须大于1',
            'count.max' => '上架商品数量不能超过10万',
        ];
    }
}

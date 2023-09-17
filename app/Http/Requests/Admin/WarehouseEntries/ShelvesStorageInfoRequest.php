<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShelvesStorageInfoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
//            'id_and_count' => [
//                'required',
//                'array',
//            ],
//            'warehouse_area' => [
//                Rule::in(Warehouse::getAreaList()),
//            ],
            // 清点ID
            'stocktake_id' => [
                'integer',
            ],
            // 零星上架数量
            'count' => [
                'integer',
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
                'required',
                'string',
                Rule::in(ShelvesManager::getSourceTypeList())
            ],
            'source_id' => [
                'required',
            ],
        ];
    }
}

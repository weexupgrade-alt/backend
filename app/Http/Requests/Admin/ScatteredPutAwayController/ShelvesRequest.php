<?php

namespace App\Http\Requests\Admin\ScatteredPutAwayController;

use App\Services\Inventory\StorageManager\StorageManager;
use Illuminate\Foundation\Http\FormRequest;

class ShelvesRequest extends FormRequest
{
    public function rules()
    {
        return array_merge(
            [
                'shelves_data' => [
                    'required',
                    'array',
                ],
                'is_preprocess' => 'nullable|boolean',
                'entry_id' => [
                    'required_if:is_preprocess,true',
                    'string',
                ],
                'box_id' => [
                    'required_if:is_preprocess,true',
                    'string',
                ],
            ],
            StorageManager::validateShelvesArray()
        );
    }

    public function messages()
    {
        return array_merge(
            [
                'shelves_data.required' => '上架数据不存在',
                'shelves_data.array' => '上架数据格式错误',
                'entry_id.required_with' => '预处理零星上架，入库单不能为空',
                'box_id.required_with' => '预处理零星上架，入库单箱子号不能为空',
            ],
            StorageManager::validateShelvesErrorMessageArray()
        );
    }
}

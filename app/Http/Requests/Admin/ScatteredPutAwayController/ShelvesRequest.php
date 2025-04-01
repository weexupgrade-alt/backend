<?php

namespace App\Http\Requests\Admin\ScatteredPutAwayController;

use App\Services\Business\Inventory\StorageManager\StorageManager;
use Illuminate\Foundation\Http\FormRequest;

class ShelvesRequest extends FormRequest
{
    public function rules()
    {
        return array_merge(
            [
                'shelves_data' => 'required|array',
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
            ],
            StorageManager::validateShelvesErrorMessageArray()
        );
    }
}

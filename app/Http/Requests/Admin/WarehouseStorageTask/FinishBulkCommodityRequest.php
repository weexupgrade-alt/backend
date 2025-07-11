<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Services\Business\Inventory\StorageManager\StorageManager;
use Illuminate\Foundation\Http\FormRequest;

class FinishBulkCommodityRequest extends FormRequest
{
    public function rules(): array
    {
        $commonShelvesValidate = StorageManager::validateShelvesArray();
        unset($commonShelvesValidate['shelves_data.*.commodity_id']);
        $rules = array_merge([
            'shelves_data' => [
                'required',
                'array',
            ],
        ], $commonShelvesValidate);
        return $rules;
    }

    public function messages(): array
    {
        return StorageManager::validateShelvesErrorMessageArray();
    }
}

<?php

namespace App\Http\Requests\Admin\OrderItem;

use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Http\Requests\Request;

class PutAwayShelvesRequest extends Request
{
    public function rules(): array
    {
        $rules = array_merge([
            'shelves_data' => [
                'required',
                'array',
            ],
            'stocktake_id' => [
                'required',
            ],
        ], StorageManager::validateShelvesArray());
        return $rules;
    }

    public function messages(): array
    {
        return StorageManager::validateShelvesErrorMessageArray();
    }
}

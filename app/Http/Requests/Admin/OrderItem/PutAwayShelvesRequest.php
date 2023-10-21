<?php

namespace App\Http\Requests\Admin\OrderItem;

use App\Services\Inventory\StorageManager\StorageManager;
use Illuminate\Foundation\Http\FormRequest;

class PutAwayShelvesRequest extends FormRequest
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
                'numeric',
            ],
        ], StorageManager::validateShelvesArray());
        return $rules;
    }

    public function messages(): array
    {
        return StorageManager::validateShelvesErrorMessageArray();
    }
}

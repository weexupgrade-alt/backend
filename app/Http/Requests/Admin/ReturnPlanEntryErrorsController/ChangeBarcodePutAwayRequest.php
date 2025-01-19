<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryErrorsController;

use App\Rules\SnowflakeId;
use App\Services\Inventory\StorageManager\StorageManager;
use Illuminate\Foundation\Http\FormRequest;

class ChangeBarcodePutAwayRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
            'shelves_data' => [
                'nullable',
                'array',
            ],
            'shelves_data.*.count' => [
                'required',
                'numeric',
                'min:1',
                'max:100000',
            ],
            'shelves_data.*.storage_area' => [
                'required',
            ],
            'shelves_data.*.maxcount' => [
                'required',
                'numeric',
                'min:1',
                'max:100000',
            ],
            'shelves_data.*.container_id' => [
                'required'
            ],
        ];
    }

    public function messages(): array
    {
        return StorageManager::validateShelvesErrorMessageArray();
    }
}

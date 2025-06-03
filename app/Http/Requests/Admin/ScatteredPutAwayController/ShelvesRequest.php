<?php

namespace App\Http\Requests\Admin\ScatteredPutAwayController;

use App\Helper;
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
                'shelves_data.required' => Helper::trans('scattered-put-away.shelves.shelves-data-not-exist'),
                'shelves_data.array' => Helper::trans('scattered-put-away.shelves.shelves-data-format-error'),
            ],
            StorageManager::validateShelvesErrorMessageArray()
        );
    }
}

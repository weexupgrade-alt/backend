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
                'shelves_data.required' => Helper::trans('scattered-put-away.shelves.shelves-data-not-exist'),
                'shelves_data.array' => Helper::trans('scattered-put-away.shelves.shelves-data-format-error'),
                'entry_id.required_if' => Helper::trans('scattered-put-away.shelves.shelves-data-entry-not-exist'),
                'box_id.required_if' => Helper::trans('scattered-put-away.shelves.shelves-data-box-not-exist'),
            ],
            StorageManager::validateShelvesErrorMessageArray()
        );
    }
}

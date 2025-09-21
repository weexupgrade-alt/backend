<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use Illuminate\Foundation\Http\FormRequest;

class PdaPutAwayRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    $entry = InboundOrder::query()->find($value);
                    if (!$entry) {  /** @phpstan-ignore-line */
                        return $fail(Helper::trans('admin-warehouse-entries.count-detail.not-found'));
                    }
                    $this->offsetSet('entry', $entry);
                }
            ],
            'nowQueryTime' => [
                'required',
            ],
        ];

        return array_merge(
            $rules,
            StorageManager::validateShelvesArray()
        );
    }

    public function messages(): array
    {
        return StorageManager::validateShelvesErrorMessageArray();
    }
}

<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\Helper;
use App\Rules\SnowflakeId;
use App\WarehouseStorage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetStorageAllowTypeRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'bail',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    // 查看下储位是否存在
                    $storage = WarehouseStorage::query()->where('id', $value)->first();
                    if (empty($storage)) {
                        return $fail(
                            Helper::trans('warehouse-storage.set-storage-allow-type.storage-not-found')
                        );
                    }
                    $this->offsetSet('storage', $storage);
                }
            ],
            'allow_type' => [
                'required',
                'string',
                Rule::in([
                    WarehouseStorage::ALLOW_TYPE_ALL,
                    WarehouseStorage::ALLOW_TYPE_OUTBOUND,
                    WarehouseStorage::ALLOW_TYPE_PUTAWAY,
                ])
            ],
        ];
    }
}

<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorageAllowTypeListRequest extends FormRequest
{
    public function rules()
    {
        $rules = [
            'layer' => [
                'nullable',
                'integer',
                'min:1'
            ],
            'container_id' => [
                'nullable',
                'integer',
                'min:1'
            ],
            'storage_area' => [
                'nullable',
                'string',
                Rule::in([
                    Warehouse::AREA_RACK,
                    Warehouse::AREA_STACK
                ])
            ],
            'allow_type' => [
                'nullable',
                'string',
                Rule::in([
                    WarehouseStorage::ALLOW_TYPE_ALL,
                    WarehouseStorage::ALLOW_TYPE_OUTBOUND,
                    WarehouseStorage::ALLOW_TYPE_PUTAWAY,
                ])
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBig(),
            GeneralParameterValidationParams::validateUserId()
        );
    }
}

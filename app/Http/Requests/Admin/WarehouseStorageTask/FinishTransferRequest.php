<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class FinishTransferRequest extends Request
{
    public function rules()
    {
        $rules = [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
            'container_id' => [
                'required',
            ],
            'storage_area' => [
                'required',
                Rule::in([Warehouse::AREA_RACK, Warehouse::AREA_STACK])
            ],
            'order_area' => [
                'nullable',
                Rule::in([Warehouse::AREA_RACK, Warehouse::AREA_STACK])
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseId()['rule']
        );
    }
}

<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class CreateCommodityTransferRequest extends Request
{
    public function rules()
    {
        $rules = [
            'commodity_id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('commodity_id'),
            ],
            'storage_area' => [
                'required',
                Rule::in([Warehouse::AREA_RACK, Warehouse::AREA_STACK])
            ],
            'container_id' => [
                'required',
            ],
            'source_type' => [
                'required',
            ],
            'count' => [
                'nullable',
                'integer',
                'bail',
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseId()['rule']
        );
    }
}

<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class CreateAppointBatchScatterdDeduceReuqest extends Request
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
            'batchIds' => [
                'required',
                'array',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdRequired()['rule']
        );
    }
}

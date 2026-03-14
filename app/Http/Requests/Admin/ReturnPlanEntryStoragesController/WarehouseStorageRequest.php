<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryStoragesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class WarehouseStorageRequest extends Request
{
    public function rules(): array
    {
        return [
            'storage_area' => [
                'nullable',
                'string',
                'in:stack,rack'
            ],
            'container_id' => [
                'nullable',
                'string',
            ],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
        ];
    }
}

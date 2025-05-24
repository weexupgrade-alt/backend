<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryStoragesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class WarehouseStorageRequest extends FormRequest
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

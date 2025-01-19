<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryStoragesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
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
                'numeric',
                'gt:0',
                'nullable',
            ],
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule'],
        ];
    }
}

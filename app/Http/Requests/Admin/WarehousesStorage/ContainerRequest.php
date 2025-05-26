<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ContainerRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'storage_area' => [
                'required',
                'string',
            ],
            'container_id' => [
                'required',
                'integer',
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseId()['rule'],
        );
    }
}

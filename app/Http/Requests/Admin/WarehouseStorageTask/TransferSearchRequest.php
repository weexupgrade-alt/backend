<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class TransferSearchRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'barCode' => [
                'required',
                'string',
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseId()['rule'],
        );
    }
}

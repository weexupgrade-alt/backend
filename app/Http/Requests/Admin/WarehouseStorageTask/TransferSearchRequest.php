<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class TransferSearchRequest extends FormRequest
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

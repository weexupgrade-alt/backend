<?php

namespace App\Http\Requests\Traits\WarehouseStorageTransferLogsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'fromContainerId' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'toContainerId' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'barcodeOrSku' => [
                'nullable',
                'string',
            ],
            'source' => [
                'nullable',
                Rule::in(['transfer', 'replenish'])
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
            GeneralParameterValidationParams::validateUserIdBig()['rule'],
        );
    }
}

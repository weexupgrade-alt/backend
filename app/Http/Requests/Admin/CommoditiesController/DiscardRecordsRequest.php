<?php

namespace App\Http\Requests\Admin\CommoditiesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class DiscardRecordsRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
            'container' => [
                'nullable',
                'string',
            ],
            'tracking' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateUserId()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

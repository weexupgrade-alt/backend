<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class UnchargedOrdersRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'queryOrderId' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

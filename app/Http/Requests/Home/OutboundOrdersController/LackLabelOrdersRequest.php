<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class LackLabelOrdersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'onlyCount'   => [
                'nullable',
            ],
            'warehouseId' => GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
        ];
    }
}

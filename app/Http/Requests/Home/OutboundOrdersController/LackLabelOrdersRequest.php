<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class LackLabelOrdersRequest extends Request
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

<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Rules\SnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class LackLabelOrdersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'onlyCount'   => [
                'nullable',
            ],
            'warehouseId' => GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
        ];
    }
}

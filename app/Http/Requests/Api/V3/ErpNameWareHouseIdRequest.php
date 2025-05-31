<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ErpNameWareHouseIdRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'warehouseId' => GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'warehouseId.integer'  => Helper::trans('erp-name-ware-house-id.messages.warehouse-id-must-be-integer'),
            'warehouseId.min'      => Helper::trans('erp-name-ware-house-id.messages.warehouse-id-must-greater-than-zero'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

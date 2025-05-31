<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ErpNameIsWareHouseIdRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'warehouseId' => 'required|integer|min:1',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'warehouseId.integer'  => Helper::trans('erp-name-is-ware-house-id.warehouseId.integer'),
            'warehouseId.required' => Helper::trans('erp-name-is-ware-house-id.warehouseId.required'),
            'warehouseId.min'      => Helper::trans('erp-name-is-ware-house-id.warehouseId.min'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

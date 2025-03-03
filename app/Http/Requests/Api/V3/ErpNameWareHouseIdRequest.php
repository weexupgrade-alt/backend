<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ErpNameWareHouseIdRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'warehouseId' => GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'warehouseId.integer'  => '仓库ID必须是整数',
            'warehouseId.min'      => '仓库ID必须大于0',
        ], GeneralParameterValidationParams::$validateErpNameMessage);
    }
}

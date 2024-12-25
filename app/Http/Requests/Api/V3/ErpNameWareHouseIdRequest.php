<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ErpNameWareHouseIdRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'erpName'     => ['required', 'string', new ERPSupportedValidation()],
            'warehouseId' => GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
        ];
    }

    public function messages(): array
    {
        return [
            'erpName.required'     => 'ERP名称必须填写',
            'erpName.string'       => 'ERP名称必须是字符串',
            'warehouseId.integer'  => '仓库ID必须是整数',
            'warehouseId.min'      => '仓库ID必须大于0',
        ];
    }
}

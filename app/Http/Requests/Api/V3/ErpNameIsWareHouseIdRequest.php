<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class ErpNameIsWareHouseIdRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'erpName'     => ['required', 'string', new ERPSupportedValidation()],
            'warehouseId' => 'required|integer|min:1',
        ];
    }

    public function messages(): array
    {
        return [
            'erpName.required'     => 'ERP名称必须填写',
            'erpName.string'       => 'ERP名称必须是字符串',
            'warehouseId.integer'  => '仓库ID必须是整数',
            'warehouseId.required' => '仓库ID必填',
            'warehouseId.min'      => '仓库ID必须大于0',
        ];
    }
}

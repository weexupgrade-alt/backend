<?php

namespace App\Http\Requests\Api\V3;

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
            'warehouseId.integer'  => '仓库ID必须是整数',
            'warehouseId.required' => '仓库ID必填',
            'warehouseId.min'      => '仓库ID必须大于0',
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

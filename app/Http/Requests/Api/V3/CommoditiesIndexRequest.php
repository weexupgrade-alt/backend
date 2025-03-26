<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class CommoditiesIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'barCodeOrSKU' => 'nullable|string',
            'name'         => 'nullable|string',
            'isEnabled'    => 'nullable|string|in:enabled,disabled',
        ], GeneralParameterValidationParams::validateErpName(), GeneralParameterValidationParams::validateLimit());
    }

    public function messages(): array
    {
        return array_merge(
            [
            'barCodeOrSKU.string' => '条形码/SKU必须是字符串',
            'name.string'         => '名称必须是字符串',
            'isEnabled.string'    => '状态必须是字符串',
            'isEnabled.in'        => '状态必须是 enabled 或 disabled',
            ],
            GeneralParameterValidationParams::$validateErpNameMessage,
            GeneralParameterValidationParams::$validateLimitMessage
        );
    }
}

<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class CommodityStockInfoIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'warehouseId'  => GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
            'barCodeOrSKU' => 'nullable|string',
            'name'         => 'nullable|string',
            'isEnabled'    => 'nullable|string|in:enabled,disabled',
        ], GeneralParameterValidationParams::validateErpName(), GeneralParameterValidationParams::validateLimit());
    }

    public function messages(): array
    {
        return array_merge(
            [
            'warehouseId.integer'  => '仓库ID必须是整数',
            'warehouseId.min'      => '仓库ID必须大于0',
            'barCodeOrSKU.string'  => 'SKU或条形码必须是字符串',
            'name.string'          => '名称必须是字符串',
            'isEnabled.string'     => '状态必须是字符串',
            'isEnabled.in'         => '状态必须是enabled或disabled',
            ],
            GeneralParameterValidationParams::$validateErpNameMessage,
            GeneralParameterValidationParams::$validateLimitMessage
        );
    }
}

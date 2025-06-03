<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class CommodityStockInfoIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'warehouseId'  => GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'barCodeOrSKU' => 'nullable|string',
            'name'         => 'nullable|string',
            'isEnabled'    => 'nullable|string|in:enabled,disabled',
        ], GeneralParameterValidationParams::validateErpName(), GeneralParameterValidationParams::validateLimit());
    }

    public function messages(): array
    {
        return array_merge(
            [
            'warehouseId.integer'  => Helper::trans('commodity-stock-info-index.messages.warehouse-id-must-be-integer'),
            'warehouseId.min'      => Helper::trans('commodity-stock-info-index.messages.warehouse-id-must-greater-than-zero'),
            'barCodeOrSKU.string'  => Helper::trans('commodity-stock-info-index.messages.barcode-or-sku-must-be-string'),
            'name.string'          => Helper::trans('commodity-stock-info-index.messages.name-must-be-string'),
            'isEnabled.string'     => Helper::trans('commodity-stock-info-index.messages.status-must-be-string'),
            'isEnabled.in'         => Helper::trans('commodity-stock-info-index.messages.status-must-be-enabled-or-disabled'),
            ],
            GeneralParameterValidationParams::validateErpNameMessage(),
            GeneralParameterValidationParams::validateLimitMessage()
        );
    }
}

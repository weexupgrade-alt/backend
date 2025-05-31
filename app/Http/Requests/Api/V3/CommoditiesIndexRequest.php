<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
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
            'barCodeOrSKU.string' => Helper::trans('commodities-index.bar-code-or-sku-must-be-string'),
            'name.string'         => Helper::trans('commodities-index.name-must-be-string'),
            'isEnabled.string'    => Helper::trans('commodities-index.status-must-be-string'),
            'isEnabled.in'        => Helper::trans('commodities-index.status-must-be-enabled-or-disabled'),
            ],
            GeneralParameterValidationParams::validateErpNameMessage(),
            GeneralParameterValidationParams::validateLimitMessage()
        );
    }
}

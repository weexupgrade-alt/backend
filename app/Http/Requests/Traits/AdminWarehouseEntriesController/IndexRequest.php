<?php

namespace App\Http\Requests\Traits\AdminWarehouseEntriesController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'state' => [
                'nullable',
                'string',
            ],
            'entryId' => [
                'nullable',
                'string',
            ],
            'isTransport' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'isOfficialShipper' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'entryType' => [
                'nullable',
                'string',
            ],
            'trackingNumber' => [
                'nullable',
                'string',
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'multiSkuOrBarCode' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

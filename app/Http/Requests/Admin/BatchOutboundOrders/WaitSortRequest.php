<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\OutboundOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WaitSortRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryOrderId' => [
                'nullable',
                'alpha_dash',
            ],
            'queryIsMultiOrder' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryHasPackage' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'queryShippingChannel' => [
                'nullable',
                'alpha_dash',
            ],
            'barCode' => [
                'nullable',
                'alpha_dash',
            ],
            'sortArea' => [
                'nullable',
                'string',
            ],
            'layer' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

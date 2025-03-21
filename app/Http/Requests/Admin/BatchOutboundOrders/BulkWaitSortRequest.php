<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class BulkWaitSortRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'queryOrderId' => [
                'nullable',
                'string',
            ],
            'barCode' => [
                'nullable',
                'string',
            ],
            'type' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (!BulkOutboundOrder::isThirdStatic($value)) {
                        return $fail('类型错误,请传入 customer_label 或 bill_to_third');
                    }
                }
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateQueryUserIdBig['rule'],
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
        );
    }
}

<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BatchOutboundOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'sortWith' => [
                Rule::in([
                    BatchOutboundOrder::SORT_WITH_MANUAL,
                    BatchOutboundOrder::SORT_WITH_ROBOT,
                ]),
            ],
            'sortArea' => [
                Rule::in([
                    BatchOutboundOrder::SORT_AREA_MIX,
                    BatchOutboundOrder::SORT_AREA_RACK,
                    BatchOutboundOrder::SORT_AREA_STACK,
                ]),
            ],
            'state' => [
                'nullable',
                'string',
            ],
            'type' => [
                'nullable',
                'string',
            ],
            'isDeleted' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'robotCompleted' => [
                'nullable',
                'alpha_dash',
            ],
            'robotJobCreated' => [
                'nullable',
                'alpha_dash',
            ]
        ];
        return $rules;
    }
}

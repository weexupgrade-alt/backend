<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\OutboundOrderPickingBatch;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'sortWith' => [
                Rule::in([
                    OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                    OutboundOrderPickingBatch::SORT_WITH_ROBOT,
                ]),
            ],
            'sortArea' => [
                Rule::in([
                    OutboundOrderPickingBatch::SORT_AREA_MIX,
                    OutboundOrderPickingBatch::SORT_AREA_RACK,
                    OutboundOrderPickingBatch::SORT_AREA_STACK,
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
    }
}

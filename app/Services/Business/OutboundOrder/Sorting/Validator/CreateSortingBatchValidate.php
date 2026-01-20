<?php

namespace App\Services\Business\OutboundOrder\Sorting\Validator;

use App\OutboundOrderPickingBatch;
use Illuminate\Validation\Rule;

class CreateSortingBatchValidate
{
    public static function rules($data): array
    {
        return [
            'admin_id' => [
                Rule::requiredIf(function () use ($data) {
                    return ($data['sortWith'] ?? OutboundOrderPickingBatch::SORT_WITH_MANUAL)
                        == OutboundOrderPickingBatch::SORT_WITH_HYBRID;
                }),
                'nullable',
                'numeric',
                'gt:0',
            ],
            'ids' => [
                'required',
                'array',
                'bail',
                'max:300',
            ],
            'sortWith' => [
                'nullable',
                Rule::in([
                    OutboundOrderPickingBatch::SORT_WITH_ROBOT,
                    OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                    OutboundOrderPickingBatch::SORT_WITH_HYBRID,
                ]),
            ],
        ];
    }

    public static function messages($data): array
    {
        return [];
    }
}

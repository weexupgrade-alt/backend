<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryController;

use App\ReturnPlanEntry;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            GeneralParameterValidationParams::validateQueryUserIdBig()['rule'],
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule'],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'multiOrderIdOrTrackingNo' => [
                'nullable',
                'string',
            ],
            'SKU' => [
                'nullable',
                'string',
            ],
            'exportExcel' => [
                Rule::in(GeneralParameterValidationParams::$validateBoolean)
            ],
            'state' => [
                'nullable',
                'string',
                'in:' . implode(
                    ',',
                    [
                        ReturnPlanEntry::STATE_DRAFT,
                        ReturnPlanEntry::STATE_CONFIRMED,
                        ReturnPlanEntry::STATE_CHECKED,
                        ReturnPlanEntry::STATE_CHECKING,
                        ReturnPlanEntry::SHOW_STATE_DELETED,
                        'stock_take',
                        'waiting_check'
                    ]
                ),
            ],
        ];
    }
}

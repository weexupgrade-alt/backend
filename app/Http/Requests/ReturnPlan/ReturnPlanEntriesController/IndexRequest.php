<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntriesController;

use App\ReturnPlanEntry;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'state'          => 'nullable|string|in:' . implode(',', [
                    ReturnPlanEntry::STATE_DRAFT,
                    ReturnPlanEntry::STATE_CONFIRMED,
                    ReturnPlanEntry::STATE_CHECKED,
                    ReturnPlanEntry::STATE_CHECKING,
                    ReturnPlanEntry::SHOW_STATE_DELETED,
                    'stock_take',
                    'waiting_check'
                ]),
            'entryId'        => [
                'nullable',
                'string',
            ],
            'warehouseId'    => GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'queryDateRange' => [
                'nullable', 'string', function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'SKU' => [
                'nullable',
                'string',
            ],
            'exportExcel' => Rule::in(GeneralParameterValidationParams::$validateBoolean)
        ];
    }
}

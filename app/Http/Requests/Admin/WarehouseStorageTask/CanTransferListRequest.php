<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CanTransferListRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'status' => [
                'nullable',
                Rule::in(['draft', 'starting', 'unstart', 'picking', 'stocking', 'on_shelf']),
            ],
            'barCode' => [
                'nullable',
                'string',
            ],
            'container_id' => [
                'nullable',
                'string',
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseId()['rule']
        );
    }

    public function messages(): array
    {
        return [
            'status.in' => Helper::trans('warehouse-storage-task.can-transfer-list.status-invalid'),
        ];
    }
}

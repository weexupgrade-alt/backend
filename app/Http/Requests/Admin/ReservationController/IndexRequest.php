<?php

namespace App\Http\Requests\Admin\ReservationController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'start' => [
                'nullable',
                'date_format:Y-m-d H:i:s'
            ],
            'end' => [
                'nullable',
                'date_format:Y-m-d H:i:s'
            ],
            'entry_id' => [
                'nullable',
                'string',
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseId()['rule'],
        );
    }
}

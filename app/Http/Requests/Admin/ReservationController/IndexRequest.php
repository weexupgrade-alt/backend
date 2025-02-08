<?php

namespace App\Http\Requests\Admin\ReservationController;

use App\Rules\SnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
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
                'integer',
                new SnowflakeId('id'),
            ],
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateWarehouseId['rule'],
        );
    }
}

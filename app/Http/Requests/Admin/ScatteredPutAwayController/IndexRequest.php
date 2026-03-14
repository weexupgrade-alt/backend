<?php

namespace App\Http\Requests\Admin\ScatteredPutAwayController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        $rules = [
            'barCode' => [
                'nullable',
                'string',
            ],
            'commit' => [
                'nullable',
                'string',
            ],
        ];
        return array_merge(
            $rules,
            GeneralParameterValidationParams::validateWarehouseIdBig()['rule']
        );
    }
}

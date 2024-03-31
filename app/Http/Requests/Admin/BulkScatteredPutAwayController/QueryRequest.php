<?php

namespace App\Http\Requests\Admin\BulkScatteredPutAwayController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class QueryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'barCode' => [
                'required',
                'string',
            ],
            'warehouseId' => [
                'required',
                'integer',
                'min:1',
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'barCode.required' => '请填写barCode',
            'warehouseId.required' => '请选择仓库',
        ];
    }
}

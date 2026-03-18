<?php

namespace App\Services\Business\InboundOrder\Show\Validator;

class AdminShowValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
            ],
            'exportExcel' => [
                'nullable',
                'boolean',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'id.required' => 'ID is required',
            'id.integer' => 'ID must be an integer',
            'id.min' => 'ID must be at least 1',
            'exportExcel.boolean' => 'Export Excel must be a boolean',
        ];
    }
}

<?php

namespace App\Services\Business\InboundOrder\Show\Validator;

class AdminShowOneBoxValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
            ],
            'boxId' => [
                'required',
                'string',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'id.required' => 'ID is required',
            'id.integer' => 'ID must be an integer',
            'id.min' => 'ID must be at least 1',
            'boxId.required' => 'Box ID is required',
            'boxId.string' => 'Box ID must be a string',
        ];
    }
}

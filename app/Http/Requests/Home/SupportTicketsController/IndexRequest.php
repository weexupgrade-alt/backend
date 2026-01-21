<?php

namespace App\Http\Requests\Home\SupportTicketsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Http\Requests\Request;

class IndexRequest extends Request
{
    public function rules(): array
    {
        return [
            'queryUserId' => [
                'integer'
            ],
            'queryStatus' => [
                'nullable',
                'string'
            ],
            'queryTicketId' => [
                'nullable',
                'string'
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'queryCatgory' => [
                'nullable',
                'string'
            ],
        ];
    }
}

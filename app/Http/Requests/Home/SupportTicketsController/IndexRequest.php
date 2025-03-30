<?php

namespace App\Http\Requests\Home\SupportTicketsController;

use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class IndexRequest extends FormRequest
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

<?php

namespace App\Http\Requests\Traits\MessagesController;

use App\Message;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'namespace' => [
                'nullable',
                'string',
            ],
            'filter_userid' => [
                'nullable',
                'integer',
                'min:80000'
            ],
            'filter_position' => [
                'nullable',
                'string',
            ],
            'status' => [
                'nullable',
                Rule::in([Message::STATUS_UNREAD, Message::STATUS_READ])
            ]
        ];

        return array_merge(
            $rules,
            GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
        );
    }
}

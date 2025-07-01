<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    public function rules()
    {
        $rules = [
            'query1' => [
                'required',
                'string',
            ],
            'query2' => [
                'nullable',
                'string',
            ],
            'skip-state-check' => [
                'nullable',
                'string',
            ],
            'source-from' => [
                'nullable',
                'string',
            ],
        ];
        return $rules;
    }
}

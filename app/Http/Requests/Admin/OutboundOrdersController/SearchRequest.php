<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Http\Requests\Request;

class SearchRequest extends Request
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

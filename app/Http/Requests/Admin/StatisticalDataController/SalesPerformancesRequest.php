<?php

namespace App\Http\Requests\Admin\StatisticalDataController;

use Illuminate\Foundation\Http\FormRequest;

class SalesPerformancesRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'duration' => [
                'nullable',
                'string',
            ],
        ];

        return $rules;
    }
}

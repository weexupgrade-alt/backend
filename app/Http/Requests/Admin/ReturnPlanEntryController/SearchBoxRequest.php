<?php

namespace App\Http\Requests\Admin\ReturnPlanEntryController;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class SearchBoxRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'query1' => 'required|string|min:1',
            'query2' => 'required|string|min:1',
            'query3' => [
                'nullable',
                'string'
            ],
        ];
    }

    /**
     * 额外的自定义验证逻辑
     */
    protected function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (strlen($this->input('query1')) >= 34 && strlen($this->input('query3')) < 1) {
                $validator->errors()->add('query3', Helper::trans('return-plan-entry.search-box.query3-required'));
            }
        });
    }
}

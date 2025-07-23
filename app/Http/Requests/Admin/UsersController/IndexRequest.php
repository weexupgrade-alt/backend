<?php

namespace App\Http\Requests\Admin\UsersController;

use App\Helper;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'username' => [
                'nullable',
                'string',
            ],
            'phone' => [
                'nullable',
                'string',
            ],
            'state' => [
                'nullable',
                'string',
            ],
            'currency' => [
                'nullable',
                Rule::in(Warehouse::getCurrencyList()),
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    return GeneralParameterValidationParams::validateDateRange($attribute, $value, $fail);
                },
            ],
            'queryName' => [
                'nullable',
                'string',
                'min:2',
                'max:50',
            ],
        ];
        return array_merge(
            $rules,
        );
    }

    // 报错提示
    public function messages(): array
    {
        return [
            'queryName.string' => Helper::trans('admin.users.query-name.string'),
            'queryName.min' => Helper::trans('admin.users.query-name.min'),
            'queryName.max' => Helper::trans('admin.users.query-name.max'),
        ];
    }
}

<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Warehouse;
use App\User;
use App\Helper;

class StoreSurchargeRequest extends FormRequest
{
    public function rules()
    {
        return [
            'user_id' => [
                'required',
                'numeric',
                'min:80000',
                function ($attribute, $value, $fail) {
                    $user = User::query()->find($value);
                    if (!$user) {
                        return $fail(Helper::trans('common.user.not-found'));
                    }
                    if ($user->isDisabled()) {
                        return $fail(Helper::trans('common.user.status-is-disabled'));
                    }
                }
            ],
            'currency' => [
                'required',
                Rule::in(Warehouse::getCurrencyList()),
            ],
            'amount' => [
                'required',
                'numeric',
                'regex:/^\d+(\.\d{1,2})?$/',
                'min:0.01'
            ],
            'remark' => [
                'required',
                'string',
                'max:1500'
            ],
            'charge_items' => [
                'required',
                'array'
            ],
            'charge_items.*.key' => [
                'required_with:charge_items',
                'string'
            ],
            'charge_items.*.name' => [
                'required_with:charge_items',
                'string'
            ],
            'charge_items.*.amount' => [
                'required_with:charge_items',
                'numeric',
                'regex:/^\d+(\.\d{1,2})?$/',
                'min:0.01'
            ],
            'confirm' => [
                'nullable',
                'boolean'
            ]
        ];
    }
}

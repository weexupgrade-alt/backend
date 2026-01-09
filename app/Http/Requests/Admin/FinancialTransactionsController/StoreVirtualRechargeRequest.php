<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Warehouse;
use App\User;
use App\Helper;

class StoreVirtualRechargeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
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
                'min:0.01'
            ],
            'remark' => [
                'required',
                'string',
                'max:1500'
            ],
            'charged_at' => [
                'required',
                'date',
                'after:tomorrow'
            ],
            'confirm' => [
                'nullable',
                'boolean'
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'charged_at.after' => __('financial-transactions.charged-at-after-today'),
        ];
    }
}

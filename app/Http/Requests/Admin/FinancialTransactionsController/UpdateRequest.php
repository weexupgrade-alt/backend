<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Warehouse;
use App\User;
use App\Rules\SnowflakeId;
use App\Models\FinancialTransaction;
use App\Helper;

class UpdateRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id')
            ],
            'user_id' => [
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
            'type' => [
                'required',
                'string',
                Rule::in(FinancialTransaction::getTypes()),
            ],
            'refund_type' => [
                Rule::when(
                    $this->input('type') === FinancialTransaction::TYPE_REFUND,
                    ['required', 'string',Rule::in(FinancialTransaction::getRefundTypes())]
                )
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
                'max:255'
            ],
            'statements' => [
                Rule::when(
                    $this->input('refund_type') === FinancialTransaction::REFUND_TYPE_STATEMENT,
                    ['required', 'array']
                )
            ],
            'statements.*.statement_id' => [
                'required',
                'string'
            ],
            'statements.*.user_id' => [
                'required_with:statements',
                'numeric',
                Rule::in([$this->input('user_id')])
            ],
            'statements.*.currency' => [
                'required_with:statements',
                'string',
                Rule::in([$this->input('currency')])
            ],
            'statements.*.out' => [
                'required_with:statements',
                'numeric',
                'regex:/^\d+(\.\d{1,2})?$/',
                'min:0.01'
            ],
            'statements.*.refund' => [
                'required_with:statements',
                'numeric',
                'regex:/^\d+(\.\d{1,2})?$/',
                'min:0.01',
                'lte:statements.*.out'
            ],
            'statements.*.remark' => [
                'required_with:statements',
                'string',
            ],
            'charge_items' => [
                Rule::when(
                    $this->input('type') === FinancialTransaction::TYPE_SURCHARGE,
                    ['required', 'array']
                )
            ],
            'charge_items.*.key' => [
                'required',
                'string'
            ],
            'charge_items.*.name' => [
                'required',
                'string'
            ],
            'charge_items.*.amount' => [
                'required',
                'numeric',
                'min:0.01'
            ],
            'charged_at' => [
                Rule::when(
                    $this->input('type') === FinancialTransaction::TYPE_VIRTUAL_RECHARGE,
                    ['required', 'date']
                )
            ],
            'attributes' => [
                'nullable',
                'array'
            ],
            'images' => [
                'nullable',
                'array'
            ]
        ];
    }
}

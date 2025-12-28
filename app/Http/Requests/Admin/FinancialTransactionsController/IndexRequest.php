<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use App\Models\FinancialTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\User;
use App\Warehouse;
use App\Helper;

class IndexRequest extends FormRequest
{
    public function rules()
    {
        return [
            'queryTransactionId' => [
                'nullable',
                'string'
            ],
            'queryUserId' => [
                'nullable',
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
            'queryType' => [
                'nullable',
                'string',
                Rule::in(array_merge(FinancialTransaction::getTypes(), FinancialTransaction::getRefundTypes()))
            ],
            'queryState' => [
                'nullable',
                'string',
                Rule::in([
                    FinancialTransaction::STATE_DRAFT,
                    FinancialTransaction::STATE_PENDING_REVIEW,
                    FinancialTransaction::STATE_FINISHED,
                    FinancialTransaction::STATE_REJECTED,
                    FinancialTransaction::SHOW_STATE_DELETED
                ])
            ],
            'currency' => [
                'nullable',
                'string',
                Rule::in(Warehouse::getCurrencyList()),
            ],
            'statementId' => [
                'nullable',
                'string'
            ],
            'queryDateRange' => [
                'nullable',
                'string',
                'regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/'
            ],
            'chargeDateRange' => [
                'nullable',
                'string',
                'regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/'
            ],
            'reviewDateRange' => [
                'nullable',
                'string',
                'regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/'
            ],
            'reviewer' => [
                'nullable',
                'string',
                Rule::in(FinancialTransaction::getReviewers())
            ],
            'creator' => [
                'nullable',
                'string'
            ],
            'reviewAmount' => [
                'nullable',
                'numeric',
                Rule::in(array_keys(config('financial')['filters']['review_amount']))
            ]
        ];
    }
}

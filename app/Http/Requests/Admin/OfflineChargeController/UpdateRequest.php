<?php

namespace App\Http\Requests\Admin\OfflineChargeController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Warehouse;
use App\Helper;
use App\User;

class UpdateRequest extends FormRequest
{
    /**
     * 确定用户是否有权限进行此请求
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * 获取应用于请求的验证规则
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
                    $user = User::query()->withoutGlobalScope(
                        \App\Scopes\DataAccessScope::class
                    )->find($value);
                    if (!$user) {
                        return $fail(Helper::trans('common.user.not-found'));
                    }
                    if ($user->isDisabled()) {
                        return $fail(Helper::trans('common.user.status-is-disabled'));
                    }
                }
            ],
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'currency' => [
                'required',
                Rule::in(Warehouse::getCurrencyList()),
                function ($attribute, $value, $fail) {
                    $remittanceCurrency = request('remittance_currency');
                    if ($remittanceCurrency === 'USD') {
                        if ($value !== 'USD') {
                            $fail(Helper::trans('offline-recharge.usd-must-usd'));
                        }
                    } elseif ($remittanceCurrency === 'CAD') {
                        if ($value !== 'CAD') {
                            $fail(Helper::trans('offline-recharge.cad-must-cad'));
                        }
                    }
                }
            ],
            'remittance_date' => 'required|date|before_or_equal:today',
            'remittance_channel' => 'required|string|max:50',
            'remittance_currency' => [
                'required',
                'in:CNY,USD,CAD'
            ],
            'payer_name' => 'required|string|max:255',
            'payment_voucher' => 'required|string',
        ];
    }

    /**
     * 获取验证错误的自定义属性名称
     *
     * @return array
     */
    public function attributes()
    {
        return [
            'amount' => Helper::trans('offline-recharge.amount'),
            'currency' => Helper::trans('offline-recharge.currency'),
            'remittance_date' => Helper::trans('offline-recharge.remittance-date'),
            'remittance_channel' => Helper::trans('offline-recharge.remittance-channel'),
            'remittance_currency' => Helper::trans('offline-recharge.remittance-currency'),
            'payer_name' => Helper::trans('offline-recharge.payer-name'),
            'payment_voucher' => Helper::trans('offline-recharge.payment-voucher'),
        ];
    }

    /**
     * 获取验证错误的自定义消息
     *
     * @return array
     */
    public function messages()
    {
        return [
            'amount.required' => Helper::trans('offline-recharge.amount-required'),
            'amount.numeric' => Helper::trans('offline-recharge.amount-numeric'),
            'amount.min' => Helper::trans('offline-recharge.amount-min'),
            'amount.max' => Helper::trans('offline-recharge.amount-max'),
            'currency.required' => Helper::trans('offline-recharge.currency-required'),
            'currency.in' => Helper::trans('offline-recharge.currency-invalid'),
            'remittance_date.required' => Helper::trans('offline-recharge.remittance-date-required'),
            'remittance_date.date' => Helper::trans('offline-recharge.remittance-date-format'),
            'remittance_date.before_or_equal' => Helper::trans('offline-recharge.remittance-date-future'),
            'remittance_channel.required' => Helper::trans('offline-recharge.remittance-channel-required'),
            'remittance_channel.max' => Helper::trans('offline-recharge.remittance-channel-max'),
            'remittance_currency.required' => Helper::trans('offline-recharge.remittance-currency-required'),
            'remittance_currency.in' => Helper::trans('offline-recharge.remittance-currency-invalid'),
            'payer_name.required' => Helper::trans('offline-recharge.payer-name-required'),
            'payer_name.max' => Helper::trans('offline-recharge.payer-name-max'),
        ];
    }
}

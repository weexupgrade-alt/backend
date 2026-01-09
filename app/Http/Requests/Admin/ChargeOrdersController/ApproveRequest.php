<?php

namespace App\Http\Requests\Admin\ChargeOrdersController;

use Illuminate\Foundation\Http\FormRequest;
use App\Helper;

class ApproveRequest extends FormRequest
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
            'bank_transaction_no' => 'required|string|max:100',
            'service_fee_amount' => [
                'required',
                'numeric',
                'min:0',
                'regex:/^\d{1,10}(\.\d{1,2})?$/',
            ],
            'remittance_amount_credited' => [
                'required',
                'numeric',
                'min:0.01',
                'regex:/^\d{1,10}(\.\d{1,2})?$/',
            ],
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
            'bank_transaction_no' => trans('offline-recharge.bank-transaction-no'),
            'service_fee_amount' => trans('offline-recharge.service-fee-amount'),
            'remittance_amount_credited' => trans('offline-recharge.remittance-amount-credited'),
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
            'regex' => Helper::trans('offline-recharge.amount-formart-error'),
            'service_fee_amount.min' => Helper::trans('offline-recharge.bank-transaction-no-min'),
            'remittance_amount_credited.min' => Helper::trans('offline-recharge.remittance-amount-credited-min'),
        ];
    }
}

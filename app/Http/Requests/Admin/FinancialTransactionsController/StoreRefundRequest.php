<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use Illuminate\Foundation\Http\FormRequest;
use App\Warehouse;
use Illuminate\Validation\Rule;
use App\Models\FinancialTransaction;
use App\User;
use App\Helper;
use App\InboundOrder;
use Illuminate\Support\Str;

class StoreRefundRequest extends FormRequest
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
            'refund_type' => [
                'required',
                'string',
                Rule::in(FinancialTransaction::getRefundTypes()),
            ],
            'refund_dimension' => [
                'required',
                'string',
                Rule::in(FinancialTransaction::getRefundDimensions()),
            ],
            'refund_warehouse_id' => [
                Rule::when(
                    $this->input('refund_dimension') === FinancialTransaction::REFUND_DIMENSION_WAREHOUSE,
                    ['required', 'numeric', function ($attribute, $value, $fail) {
                        $warehouse = Warehouse::query()->find($value);
                        if (!$warehouse) {
                            return $fail(Helper::trans('common.warehouse.not-found'));
                        }
                    }]
                )
            ],
            'refund_inbound_orders' => [
                Rule::when(
                    $this->input('refund_dimension') === FinancialTransaction::REFUND_DIMENSION_INBOUND_ORDERS,
                    ['required', 'string', function ($attribute, $value, $fail) {
                        $inboundOrders = explode(",", $value);
                        foreach ($inboundOrders as $inboundOrderId) {
                            $inboundOrder = InboundOrder::query()->where("entryId", $inboundOrderId)->first();
                            if (!$inboundOrder) {
                                return $fail(Helper::trans('common.inbound-order.not-found', ['entryId' => $inboundOrderId]));
                            }

                            if (!in_array($inboundOrder->state, [InboundOrder::STATE_SHIPPING, InboundOrder::STATE_RESERVED, InboundOrder::SHOW_STATE_STOCKING, InboundOrder::STATE_ON_SHELVES])) {
                                return $fail(Helper::trans('financial-transactions.inbound-order.wrong-state', ['entryId' => $inboundOrderId]));
                            }
                        }
                    }]
                )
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
            'attachments' => [
                'nullable',
                'array'
            ],
            'images' => [
                'nullable',
                'array'
            ],
            'confirm' => [
                'nullable',
                'boolean'
            ]
        ];
    }

    protected function prepareForValidation()
    {
        // 使用 merge() 方法覆盖原始输入值
        $this->merge([
            // 替换全角逗号为半角逗号
            'refund_inbound_orders' => Str::replace('，', ',', trim($this->input('refund_inbound_orders'))),
        ]);
    }
}

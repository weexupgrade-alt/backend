<?php

namespace App\Http\Requests\Admin\FinancialTransactionsController;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Warehouse;
use App\User;
use App\Models\FinancialTransaction;
use App\Helper;
use App\InboundOrder;
use Illuminate\Support\Str;

class UpdateRequest extends FormRequest
{
    public function rules()
    {
        return [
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
            'refund_dimension' => [
                Rule::when(
                    $this->input('type') === FinancialTransaction::TYPE_REFUND,
                    ['required', 'string',Rule::in(FinancialTransaction::getRefundDimensions())]
                )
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
                    ['required', 'date', 'after:tomorrow']
                ),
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

    protected function prepareForValidation()
    {
        // 使用 merge() 方法覆盖原始输入值
        $this->merge([
            // 替换全角逗号为半角逗号
            'refund_inbound_orders' => Str::replace('，', ',', trim($this->input('refund_inbound_orders'))),
        ]);
    }

    public function messages(): array
    {
        return [
            'charged_at.after' => __('financial-transactions.charged-at-after-today'),
        ];
    }
}

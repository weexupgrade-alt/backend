<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Scopes\OutboundOrderTypeScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use App\Helper;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('id');

        // 获取订单
        try {
            $order = $this->getOneOrder($id);
        } catch (LogicException $e) {
            throw ValidationException::withMessages([
                'id' => [$e->getMessage()]
            ]);
        }

        $rules = [
            'id'            => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'actual_weight' => [
                'nullable',
                'numeric',
                'gt:0',
            ],
            'actual_length' => [
                'nullable',
                'numeric',
                'gt:0',
            ],
            'actual_width'  => [
                'nullable',
                'numeric',
                'gt:0',
            ],
            'actual_height' => [
                'nullable',
                'numeric',
                'gt:0',
            ],
        ];

        if ($order->isSingle()) { // 如果是 single 单， 不需要测量实际重量和尺寸 #4198
            $rules['actual_weight'] = ['nullable', 'in:null'];
            $rules['actual_length'] = ['nullable', 'in:null'];
            $rules['actual_width']  = ['nullable', 'in:null'];
            $rules['actual_height'] = ['nullable', 'in:null'];
        }
        return $rules;
    }

    /**
     * 获取订单
     * @throws LogicException
     */
    private function getOneOrder($id)
    {
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->find($id);

        if (!$order) {
            throw new LogicException(Helper::trans("outbound-orders.common.order-not-found"));
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            return BulkOutboundOrder::find($id);
        }

        return $order;
    }

    public function messages()
    {
        return [
            'id.required'            => Helper::trans('scan-order.update.id-required'),
            'id.integer'             => Helper::trans('scan-order.update.id-integer'),
            'id.min'                 => Helper::trans('scan-order.update.id-min'),
            'id.snowflake_id'        => Helper::trans('scan-order.update.id-snowflake-id'),
            'actual_weight.required' => Helper::trans('scan-order.update.actual-weight-required'),
            'actual_weight.numeric'  => Helper::trans('scan-order.update.actual-weight-numeric'),
            'actual_weight.gt'       => Helper::trans('scan-order.update.actual-weight-gt'),
            'actual_length.required' => Helper::trans('scan-order.update.actual-length-required'),
            'actual_length.numeric'  => Helper::trans('scan-order.update.actual-length-numeric'),
            'actual_length.gt'       => Helper::trans('scan-order.update.actual-length-gt'),
            'actual_width.required'  => Helper::trans('scan-order.update.actual-width-required'),
            'actual_width.numeric'   => Helper::trans('scan-order.update.actual-width-numeric'),
            'actual_width.gt'        => Helper::trans('scan-order.update.actual-width-gt'),
            'actual_height.required' => Helper::trans('scan-order.update.actual-height-required'),
            'actual_height.numeric'  => Helper::trans('scan-order.update.actual-height-numeric'),
            'actual_height.gt'       => Helper::trans('scan-order.update.actual-height-gt'),

            'actual_weight.in' => Helper::trans('scan-order.update.actual-weight-in'),
            'actual_length.in' => Helper::trans('scan-order.update.actual-length-in'),
            'actual_width.in'  => Helper::trans('scan-order.update.actual-width-in'),
            'actual_height.in' => Helper::trans('scan-order.update.actual-height-in'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}

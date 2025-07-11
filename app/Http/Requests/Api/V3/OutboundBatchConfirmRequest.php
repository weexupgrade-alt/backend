<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\ShippingOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OutboundBatchConfirmRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'ids'           => [
                'nullable',
                'array',
                'min:1',
                'max:50',
            ],
            'ids.*'         => [
                'nullable',
                'bail',
                'string',
                new SnowflakeId('id'),
            ],
            'specificIds'   => [
                'nullable',
                'array',
                'min:1',
                'max:50',
            ],
            'specificIds.*' => [
                'nullable',
                'bail',
                'string',
                new SnowflakeId('id'),
            ],
            'currentState'  => [
                'nullable',
                'string',
                'in:' . ShippingOrder::STATE_DRAFT
            ],
            'preCheck'      =>
                [
                    'nullable',
                    Rule::in(GeneralParameterValidationParams::$validateBoolean)
                ],
            'warehouseId'        =>
                GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'multiOrderIds'      => 'nullable|string',//订单号/跟踪号
            'multiErpOrderIds'   => 'nullable|string',//erp订单号
            'multiBarCodeOrSKU'  => 'nullable|string',//SKU/条码
            'contactName'        => 'nullable|string',//收件人
            'refNo'              => 'nullable|string',//参考号
            //类型 出库单类型：outbound_order 一件代发单，customer_label 三方 面单上传，bill_to_third 三方 面单直连
            'orderType'          => 'nullable|string|in:outbound_order,customer_label,bill_to_third',
            'shippingChannelKey' => 'nullable|string',//物流渠道
            ///^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/ 这个格式 正则匹配
            'createdAtDateRange' => 'nullable|string|regex:/^\d{4}-\d{2}-\d{2} - \d{4}-\d{2}-\d{2}$/',//创建时间范围
            'isMultiOrder'       =>  Rule::in(GeneralParameterValidationParams::$validateBoolean),//是否多单
            'trackingStatus'     => 'nullable|string',//物流状态
            'isOutOfStock'       =>  Rule::in(GeneralParameterValidationParams::$validateBoolean),//是否缺货
            'isTransport'        =>  Rule::in(GeneralParameterValidationParams::$validateBoolean),//是否转运
            'isCustomChannel'    =>  Rule::in(GeneralParameterValidationParams::$validateBoolean),//是否自提
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'ids.array'         => Helper::trans('outbound-batch-confirm.messages.ids-array'),
            'ids.min'           => Helper::trans('outbound-batch-confirm.messages.ids-min'),
            'ids.max'           => Helper::trans('outbound-batch-confirm.messages.ids-max'),
            'ids.*.string'      => Helper::trans('outbound-batch-confirm.messages.ids-array'),
            'ids.*.SnowflakeId' => Helper::trans('outbound-batch-confirm.messages.ids-snowflake-id'),

            'specificIds.array'         => Helper::trans('outbound-batch-confirm.messages.ids-array'),
            'specificIds.min'           => Helper::trans('outbound-batch-confirm.messages.ids-min'),
            'specificIds.max'           => Helper::trans('outbound-batch-confirm.messages.ids-max'),
            'specificIds.*.string'      => Helper::trans('outbound-batch-confirm.messages.ids-array'),
            'specificIds.*.SnowflakeId' => Helper::trans('outbound-batch-confirm.messages.ids-snowflake-id'),

            'currentState.required' => Helper::trans('outbound-batch-confirm.messages.current-state-required'),
            'currentState.string'   => Helper::trans('outbound-batch-confirm.messages.current-state-required'),
            'currentState.in'       => Helper::trans('outbound-batch-confirm.messages.current-state-in'),

            'multiOrderIds.string'          => Helper::trans('outbound-batch-confirm.messages.multi-order-ids-string'),
            'multiErpOrderIds.string'       => Helper::trans('outbound-batch-confirm.messages.multi-erp-order-ids-string'),
            'multiBarCodeOrSKU.string'      => Helper::trans('outbound-batch-confirm.messages.multi-barcode-or-sku-string'),
            'contactName.string'            => Helper::trans('outbound-batch-confirm.messages.contact-name-string'),
            'refNo.string'                  => Helper::trans('outbound-batch-confirm.messages.ref-no-string'),
            'orderType.string'              => Helper::trans('outbound-batch-confirm.messages.order-type-string'),
            'shippingChannelKey.string'     => Helper::trans('outbound-batch-confirm.messages.shipping-channel-key-string'),
            'createdAtDateRange.string'     => Helper::trans('outbound-batch-confirm.messages.created-at-date-range-string'),
            'createdAtDateRange.date_range' => Helper::trans('outbound-batch-confirm.messages.created-at-date-range-regex'),
            'trackingStatus.string'         => Helper::trans('outbound-batch-confirm.messages.tracking-status-string'),
            'warehouseId.integer'           => Helper::trans('outbound-batch-confirm.messages.warehouse-id-integer'),
            'warehouseId.min'               => Helper::trans('outbound-batch-confirm.messages.warehouse-id-min'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

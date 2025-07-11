<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\OutboundOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OutboundOrderIndexRequest extends FormRequest
{
    protected array $state = [
        OutboundOrder::STATE_DRAFT,
        OutboundOrder::STATE_WAITING_FOR_SUB_BOX,
        OutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
        OutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
        OutboundOrder::STATE_WAITING_FOR_SORT,
        OutboundOrder::STATE_SORTING,
        OutboundOrder::STATE_SORTED,
        OutboundOrder::STATE_ACCOUNTING_INVENTORY,
        OutboundOrder::STATE_WAITING_FOR_TRACKING,
        OutboundOrder::STATE_WAITING_FOR_SHIP,
        OutboundOrder::STATE_WAITING_FOR_MEASUREMENT,
        OutboundOrder::STATE_UNCHARGED,
        OutboundOrder::STATE_CHARGING,
        OutboundOrder::STATE_FINISHED,
        'deleted'
    ];

    public function rules(): array
    {
        return array_merge([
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
            'currentState'       => 'nullable|string|in:' . implode(',', $this->state),//订单状态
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
            'multiOrderIds.string'          => Helper::trans('outbound-order-index.multi-order-ids-string'),
            'multiErpOrderIds.string'       => Helper::trans('outbound-order-index.multi-erp-order-ids-string'),
            'multiBarCodeOrSKU.string'      => Helper::trans('outbound-order-index.multi-barcode-sku-string'),
            'contactName.string'            => Helper::trans('outbound-order-index.contact-name-string'),
            'refNo.string'                  => Helper::trans('outbound-order-index.ref-no-string'),
            'orderType.string'              => Helper::trans('outbound-order-index.order-type-string'),
            'shippingChannelKey.string'     => Helper::trans('outbound-order-index.shipping-channel-key-string'),
            'createdAtDateRange.string'     => Helper::trans('outbound-order-index.created-at-date-range-string'),
            'createdAtDateRange.date_range' => Helper::trans('outbound-order-index.created-at-date-range-format'),
            'currentState.string'           => Helper::trans('outbound-order-index.current-state-string'),
            'currentState.in'               => Helper::trans('outbound-order-index.current-state-in', ['state' => implode(',', $this->state)]),
            'trackingStatus.string'         => Helper::trans('outbound-order-index.tracking-status-string'),
            'warehouseId.integer'           => Helper::trans('outbound-order-index.warehouse-id-integer'),
            'warehouseId.min'               => Helper::trans('outbound-order-index.warehouse-id-min'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

<?php

namespace App\Http\Requests\Api\V3;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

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
        OutboundOrder::STATE_UNCHARGED,
        OutboundOrder::STATE_CHARGING,
        OutboundOrder::STATE_FINISHED,
    ];

    public function rules(): array
    {
        return [
            'erpName'            => ['required', 'string', new ERPSupportedValidation()],
            'warehouseId'        =>
                GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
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
            'isMultiOrder'       => 'nullable|bool',//是否多单
            'trackingStatus'     => 'nullable|string',//物流状态
            'isOutOfStock'       => 'nullable|bool',//是否缺货
            'isTransport'        => 'nullable|bool',//是否转运
            'isCustomChannel'    => 'nullable|bool',//是否自提
        ];
    }

    public function messages(): array
    {
        return [
            'erpName.required'              => 'ERP名称必须填写',
            'erpName.string'                => 'ERP名称必须是字符串',
            'multiOrderIds.string'          => '订单号/跟踪号必须是字符串',
            'multiErpOrderIds.string'       => 'erp订单号必须是字符串',
            'multiBarCodeOrSKU.string'      => 'SKU/条码必须是字符串',
            'contactName.string'            => '收件人必须是字符串',
            'refNo.string'                  => '参考号必须是字符串',
            'orderType.string'              => '出库单类型必须是字符串',
            'shippingChannelKey.string'     => '物流渠道必须是字符串',
            'createdAtDateRange.string'     => '创建时间范围必须是字符串',
            'createdAtDateRange.date_range' => '创建时间范围格式错误',
            'currentState.string'           => '订单状态必须是字符串',
            'currentState.in'               => '订单状态必须是' . implode(',', $this->state),
            'isMultiOrder.bool'             => '是否多单必须是布尔值',
            'trackingStatus.string'         => '物流状态必须是字符串',
            'isOutOfStock.bool'             => '是否缺货必须是布尔值',
            'isTransport.bool'              => '是否转运必须是布尔值',
            'isCustomChannel.bool'          => '是否自提必须是布尔值',
            'warehouseId.integer'           => '仓库ID必须是整数',
            'warehouseId.min'               => '仓库ID必须大于0',
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V3;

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
            'ids.array'         => '出库单参数错误',
            'ids.min'           => '至少选择一个出库单',
            'ids.max'           => '最多选择 50 个出库单',
            'ids.*.string'      => '出库单参数错误',
            'ids.*.SnowflakeId' => '出库单 ID 格式错误',

            'specificIds.array'         => '出库单参数错误',
            'specificIds.min'           => '至少选择一个出库单',
            'specificIds.max'           => '最多选择 50 个出库单',
            'specificIds.*.string'      => '出库单参数错误',
            'specificIds.*.SnowflakeId' => '出库单 ID 格式错误',

            'currentState.required' => '当前状态参数错误',
            'currentState.string'   => '当前状态参数错误',
            'currentState.in'       => '请先选择合适的状态',

            'multiOrderIds.string'          => '订单号/跟踪号必须是字符串',
            'multiErpOrderIds.string'       => 'ERP订单号必须是字符串',
            'multiBarCodeOrSKU.string'      => 'SKU/条码必须是字符串',
            'contactName.string'            => '收件人必须是字符串',
            'refNo.string'                  => '参考号必须是字符串',
            'orderType.string'              => '出库单类型必须是字符串',
            'shippingChannelKey.string'     => '物流渠道必须是字符串',
            'createdAtDateRange.string'     => '创建时间范围必须是字符串',
            'createdAtDateRange.date_range' => '创建时间范围格式错误',
            'trackingStatus.string'         => '物流状态必须是字符串',
            'warehouseId.integer'           => '仓库ID必须是整数',
            'warehouseId.min'               => '仓库ID必须大于0',
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

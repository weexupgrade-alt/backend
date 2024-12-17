<?php

namespace App\Http\Requests\Api\V3;

use App\OutboundOrder;
use Illuminate\Foundation\Http\FormRequest;

class OutboundOrderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return match ($this->input('orderType')) {
            'outbound_order' => $this->outboundOrderRules(),
            'customer_label' => (new OutboundOrderCustomerLabelRequest)->rules(),
            'bill_to_third' => (new OutboundOrderBillToThirdRequest)->rules(),
            default => [
                'orderType' => 'required|string',
            ],
        };

    }
    public function messages(): array
    {
        return match ($this->input('orderType')) {
            'outbound_order' => $this->outboundOrderMessage(),
            'customer_label' => (new OutboundOrderCustomerLabelRequest)->messages(),
            'bill_to_third' => (new OutboundOrderBillToThirdRequest)->messages(),
            default => [
                'orderType.required' => '订单类型必填',
                'orderType.string'   => '订单类型必须是字符串',
            ],
        };
    }

    public function outboundOrderRules(): array
    {
        return [
            // 判断包材类型
            'packageType' => 'in:' . implode(
                    ',',
                    [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX, OutboundOrder::PACKAGE_TYPE_NULL
                    ]
                ),
            'consigneeAddress'              => 'required|array',
            'consigneeAddress.country'      => 'string',
            'consigneeAddress.contactName' => 'required|string',//联系人姓名
            'consigneeAddress.state'        => 'required|string',//省份/州
            'consigneeAddress.city'         => 'required|string',//城市
            'consigneeAddress.street1'      => 'required|string',//地址1
            'consigneeAddress.street2'      => 'string',//地址2
            'consigneeAddress.postalCode'  => 'required|string',//邮编
            'consigneeAddress.phone'        => 'required|string',//联系电话
            'shippingChannelKey'            => 'required|string',//物流渠道
            'isSigcon'                      => 'boolean',//是否签收
            'refNo'                         => 'string',//参考号
            'shopName'                      => 'string',//店铺名称
            'remark'                        => 'string',//备注
            'items'                         => 'required|array',//商品
            'items.*.id'                    => 'required|string',//商品id
            'items.*.count'                 => 'required|integer',//商品数量
            'erpName'                       => 'required|string',
        ];
    }

    public function outboundOrderMessage(): array
    {
        return [
            'packageType.in'                         => '包材类型不合法',
            'consigneeAddress.contact_name.required' => '联系人姓名必填',
            'consigneeAddress.country.string'        => '国家必须是字符串',
            'consigneeAddress.state.required'        => '省份/州必填',
            'consigneeAddress.city.required'         => '城市必填',
            'consigneeAddress.street1.required'      => '地址1必填',
            'consigneeAddress.postal_code.required'  => '邮编必填',
            'consigneeAddress.phone.required'        => '联系电话必填',
            'shippingChannelKey.required'            => '物流渠道必填',
            'items.required'                         => '商品必填',
            'items.*.id.required'                    => '商品id必填',
            'items.*.count.required'                 => '商品数量必填',
            'items.*.count.integer'                  => '商品数量必须是整数',
            'erpName.required'                       => 'erp名称必填',
        ];
    }


}

<?php

namespace App\Http\Requests\Api\V3;

use App\OutboundOrder;
use Illuminate\Foundation\Http\FormRequest;

class OutboundOrderBillToThirdRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'deliveries'                                                    => 'required|array',
            'deliveries.*.boxes'                                            => 'required|array',
            'deliveries.*.boxes.*.items'                                    => 'required|array',
            'deliveries.*.boxes.*.items.*.id'                               => 'required|string',
            'deliveries.*.boxes.*.items.*.count'                            => 'required|integer',
            'deliveries.*.boxes.*.packageType'    => 'required|string|in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX
                    ]
            ),
            'deliveries.*.formData'                                         => 'required|array',
            'deliveries.*.formData.shipFrom'                                => 'array',
            'deliveries.*.formData.shipFrom.contactName'                    => 'string',
            'deliveries.*.formData.shipFrom.phone'                          => 'string',
            'deliveries.*.formData.reference_1'                             => 'string',
            'deliveries.*.formData.reference_2'                             => 'string',
            'deliveries.*.formData.shippingChannelKey'                      => 'required|string',
            'deliveries.*.formData.billThirdParty'                          => 'array',
            'deliveries.*.formData.billThirdParty.billThirdPartyAccount'    => 'string',
            'deliveries.*.formData.billThirdParty.billThirdPartyPostalCode' => 'string',
            'deliveries.*.formData.shipTo'                                  => 'required|array',
            'deliveries.*.formData.shipTo.contactName'                      => 'required|string',
            'deliveries.*.formData.shipTo.phone'                            => 'string',
            'deliveries.*.formData.shipTo.email'                            => 'string',
            'deliveries.*.formData.shipTo.street1'                          => 'string',
            'deliveries.*.formData.shipTo.street2'                          => 'string',
            'deliveries.*.formData.shipTo.country'                          => 'required|string',
            'deliveries.*.formData.shipTo.state'                            => 'required|string',
            'deliveries.*.formData.shipTo.city'                             => 'required|string',
            'deliveries.*.formData.shipTo.postalCode'                       => 'required|string',
            'warehouseId'                                                   => 'required|max:999999999999999999',
            'erpName'                                                       => 'required|string',
            'isTransport'                                                   => 'nullable',
        ];
    }

    public function messages(): array
    {
        return [
            'deliveries.required'                                                  => '发货信息必填',
            'deliveries.array'                                                     => '发货信息必须是数组',
            'deliveries.*.boxes.required'                                          => '箱子必填',
            'deliveries.*.boxes.array'                                             => '箱子必须是数组',
            'deliveries.*.boxes.*.items.required'                                  => '箱子商品必填',
            'deliveries.*.boxes.*.items.array'                                     => '箱子商品必须是数组',
            'deliveries.*.boxes.*.items.*.id.required'                             => '箱子商品id必填',
            'deliveries.*.boxes.*.items.*.id.string'                               => '箱子商品id必须是字符串',
            'deliveries.*.boxes.*.items.*.count.integer'                           => '箱子商品数量必须是整数',
            'deliveries.*.boxes.*.items.*.count.required'                          => '箱子商品数量必填',
            'deliveries.*.boxes.*.packageType.required'                            => '箱子类型必填',
            'deliveries.*.boxes.*.packageType.string'                              => '箱子类型必须是字符串',
            'deliveries.*.boxes.*.packageType.in'                                  => '箱子类型错误',
            'deliveries.*.formData.required'                                       => '发货信息必填',
            'deliveries.*.formData.array'                                          => '发货信息必须是数组',
            'deliveries.*.formData.shipFrom.array'                                 => '发货信息发货人必须是数组',
            'deliveries.*.formData.shipFrom.contactName.string'                    => '发货信息发货人联系人必须是字符串',
            'deliveries.*.formData.shipFrom.phone.string'                          => '发货信息发货人电话必须是字符串',
            'deliveries.*.formData.reference_1.string'                             => '发货信息参考号1必须是字符串',
            'deliveries.*.formData.reference_2.string'                             => '发货信息参考号2必须是字符串',
            'deliveries.*.formData.shippingChannelKey.required'                    => '发货信息物流渠道必填',
            'deliveries.*.formData.shippingChannelKey.string'                      => '发货信息物流渠道必须是字符串',
            'deliveries.*.formData.billThirdParty.required'                        => '发货信息第三方账单必填',
            'deliveries.*.formData.billThirdParty.array'                           => '发货信息第三方账单必须是数组',
            'deliveries.*.formData.billThirdParty.billThirdPartyAccount.string'    => '发货信息第三方账单账号必须是字符串',
            'deliveries.*.formData.billThirdParty.billThirdPartyPostalCode.string' => '发货信息第三方账单邮编必须是字符串',
            'deliveries.*.formData.shipTo.required'                                => '发货信息收货人必填',
            'deliveries.*.formData.shipTo.array'                                   => '发货信息收货人必须是数组',
            'deliveries.*.formData.shipTo.contactName.required'                    => '发货信息收货人联系人必填',
            'deliveries.*.formData.shipTo.contactName.string'                      => '发货信息收货人联系人必须是字符串',
            'deliveries.*.formData.shipTo.phone.string'                            => '发货信息收货人电话必须是字符串',
            'deliveries.*.formData.shipTo.email.string'                            => '发货信息收货人邮箱必须是字符串',
            'deliveries.*.formData.shipTo.street1.string'                          => '发货信息收货人地址1必须是字符串',
            'deliveries.*.formData.shipTo.street2.string'                          => '发货信息收货人地址2必须是字符串',
            'deliveries.*.formData.shipTo.country.required'                        => '发货信息收货人国家必填',
            'deliveries.*.formData.shipTo.country.string'                          => '发货信息收货人国家必须是字符串',
            'deliveries.*.formData.shipTo.state.required'                          => '发货信息收货人省份必填',
            'deliveries.*.formData.shipTo.state.string'                            => '发货信息收货人省份必须是字符串',
            'deliveries.*.formData.shipTo.city.required'                           => '发货信息收货人城市必填',
            'deliveries.*.formData.shipTo.city.string'                             => '发货信息收货人城市必须是字符串',
            'deliveries.*.formData.shipTo.postalCode.required'                     => '发货信息收货人邮编必填',
            'deliveries.*.formData.shipTo.postalCode.string'                       => '发货信息收货人邮编必须是字符串',
            'warehouseId.required'                                                 => '仓库id必填',
            'warehouseId.max'                                                      => '仓库id错误',
            'erpName.required'                                                     => 'erp名称必填',
        ];
    }
}

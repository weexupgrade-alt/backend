<?php

namespace App\Http\Requests\Api\V3;

use App\OutboundOrder;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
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
        return array_merge([
            'items'               => 'required|array',
            'items.*.commodityId' => 'required|string|regex:/^\d+$/',
            'items.*.count'       => 'required|integer',
            'packageType'         => 'in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX, OutboundOrder::PACKAGE_TYPE_NULL
                    ]
            ),

            'formData'                    => 'required|array',
            'formData.shipTo.contactName' => 'required|string',
            'formData.shipTo.country'     => 'required|string',
            'formData.shipTo.state'       => 'required|string',
            'formData.shipTo.city'        => 'required|string',
            'formData.shipTo.postalCode'  => 'required|string',
            'formData.shipTo.street1'     => 'nullable|string',
            'formData.shipTo.phone'       => 'nullable|string',
            'formData.shipTo.email'       => 'nullable|string',
            'formData.shipTo.street2'     => 'nullable|string',

            'formData.shipFrom'             => 'array',
            'formData.shipFrom.phone'       => 'nullable|string',
            'formData.shipFrom.contactName' => 'nullable|string',

            'formData.billThirdParty'                          => 'array',
            'formData.billThirdParty.billThirdPartyAccount'    => 'nullable|string',
            'formData.billThirdParty.billThirdPartyPostalCode' => 'nullable|string',

            'formData.reference_1'        => 'nullable|string',
            'formData.reference_2'        => 'nullable|string',
            'formData.shippingChannelKey' => 'required|string',

            'formData.shipTo' => 'required|array',
            'packingSlipFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['jpg', 'jpeg', 'gif', 'bmp', 'png', 'pdf'],
                    '箱唛图片必须是 jpg、jpeg、gif、bmp、png 或 pdf 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）'
                )
            ],

            'warehouseId' =>
                GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'erpOrderId' => 'nullable|string',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'items.array'                                             => '箱子产品必须是数组',
            'items.*.commodityId.required'                            => '箱子产品ID必填',
            'items.*.commodityId.regex'                               => '箱子产品ID格式错误',
            'items.*.count.integer'                                   => '箱子产品数量必须是整数',
            'items.*.count.required'                                  => '箱子产品数量必填',
            'packageType.in'                                          => '包材类型错误',
            'formData.required'                                       => '发货信息必填',
            'formData.array'                                          => '发货信息必须是数组',
            'formData.shipFrom.array'                                 => '发货信息发货人必须是数组',
            'formData.shipFrom.contactName.string'                    => '发货信息发货人联系人必须是字符串',
            'formData.shipFrom.phone.string'                          => '发货信息发货人电话必须是字符串',
            'formData.reference_1.string'                             => '发货信息参考号1必须是字符串',
            'formData.reference_2.string'                             => '发货信息参考号2必须是字符串',
            'formData.shippingChannelKey.required'                    => '发货信息物流渠道必填',
            'formData.shippingChannelKey.string'                      => '发货信息物流渠道必须是字符串',
            'formData.billThirdParty.required'                        => '发货信息第三方账单必填',
            'formData.billThirdParty.array'                           => '发货信息第三方账单必须是数组',
            'formData.billThirdParty.billThirdPartyAccount.string'    => '发货信息第三方账单账号必须是字符串',
            'formData.billThirdParty.billThirdPartyPostalCode.string' => '发货信息第三方账单邮编必须是字符串',
            'formData.shipTo.required'                                => '发货信息收货人必填',
            'formData.shipTo.array'                                   => '发货信息收货人必须是数组',
            'formData.shipTo.contactName.required'                    => '发货信息收货人联系人必填',
            'formData.shipTo.contactName.string'                      => '发货信息收货人联系人必须是字符串',
            'formData.shipTo.phone.string'                            => '发货信息收货人电话必须是字符串',
            'formData.shipTo.email.string'                            => '发货信息收货人邮箱必须是字符串',
            'formData.shipTo.street1.string'                          => '发货信息收货人地址1必须是字符串',
            'formData.shipTo.street2.string'                          => '发货信息收货人地址2必须是字符串',
            'formData.shipTo.country.required'                        => '发货信息收货人国家必填',
            'formData.shipTo.country.string'                          => '发货信息收货人国家必须是字符串',
            'formData.shipTo.state.required'                          => '发货信息收货人省份必填',
            'formData.shipTo.state.string'                            => '发货信息收货人省份必须是字符串',
            'formData.shipTo.city.required'                           => '发货信息收货人城市必填',
            'formData.shipTo.city.string'                             => '发货信息收货人城市必须是字符串',
            'formData.shipTo.postalCode.required'                     => '发货信息收货人邮编必填',
            'formData.shipTo.postalCode.string'                       => '发货信息收货人邮编必须是字符串',
            'warehouseId.integer'                                     => '仓库ID必须是整数',
            'warehouseId.min'                                         => '仓库ID必须大于0',
            'packingSlipFileBase64.string'                            => '箱唛格式错误',
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

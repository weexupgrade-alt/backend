<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\OutboundOrder;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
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
            'customer_label' => (new OutboundOrderCustomerLabelRequest())->rules(),
            'bill_to_third' => (new OutboundOrderBillToThirdRequest())->rules(),
            default => [
                'orderType' => 'required|string|in:outbound_order,customer_label,bill_to_third',
                'erpOrderId' => 'required|string',
            ],
        };
    }

    public function messages(): array
    {
        return match ($this->input('orderType')) {
            'outbound_order' => $this->outboundOrderMessage(),
            'customer_label' => (new OutboundOrderCustomerLabelRequest())->messages(),
            'bill_to_third' => (new OutboundOrderBillToThirdRequest())->messages(),
            default => [
                'orderType.required' => Helper::trans('outbound-order.messages.order-type-required'),
                'orderType.string'   => Helper::trans('outbound-order.messages.order-type-string'),
                'orderType.in'       => Helper::trans('outbound-order.messages.order-type-invalid'),
                'erpOrderId.required' => Helper::trans('outbound-order.messages.erp-order-id-required'),
                'erpOrderId.string'  => Helper::trans('outbound-order.messages.erp-order-id-string'),
            ],
        };
    }

    public function outboundOrderRules(): array
    {
        return array_merge([
            'consigneeAddress'             => 'required|array',
            'consigneeAddress.contactName' => 'required|string',//联系人姓名
            'consigneeAddress.state'       => 'required|string',//省份/州
            'consigneeAddress.city'        => 'required|string',//城市
            'consigneeAddress.street1'     => 'required|string',//地址1
            'consigneeAddress.postalCode'  => 'required|string',//邮编
            'consigneeAddress.country'     => 'string|max:2|in:' . GeneralParameterValidationParams::getSupportedCountryCodes(), // 国家
            'consigneeAddress.street2'     => 'string',//地址2
            'consigneeAddress.phone'       => 'string',//联系电话

            'items'               => 'required|array',//产品
            // 必须是数字
            'items.*.commodityId' => 'required|string|regex:/^\d+$/',//产品ID
            'items.*.count'       => 'required|integer',//产品数量
            // 判断包材类型
            'packageType'         => 'in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX, OutboundOrder::PACKAGE_TYPE_NULL
                    ]
            ),
            'shippingChannelKey'  => 'required|string',//物流渠道
            'isSigcon'            => 'boolean',//是否签收
            'refNo'               => 'string',//参考号
            'shopName'            => 'string',//店铺名称
            'remark'              => 'string',//备注
            'erpOrderId'          => 'required|string',
            'warehouseId'         => GeneralParameterValidationParams::validateWarehouseIdBigRequired()['rule']['warehouseId'],
            // 箱唛、装箱单、发票、其他 pdf
            'packingSlipFileBase64' => [// 箱唛
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order.messages.packing-slip-base64-error')
                )
            ],
            // packing_list_url 装箱单
            'packingListFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order.messages.packing-list-base64-error')
                )
            ],
            // invoice_url 发票
            'invoiceFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order.messages.invalid-base64-error')
                )
            ],
            // other_url 其他
            'otherFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['pdf'],
                    Helper::trans('outbound-order.messages.other-base64-error')
                )
            ],
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function outboundOrderMessage(): array
    {
        return array_merge([
            'packageType.in'                         => Helper::trans('outbound-order.outbound-order-message.package-type-invalid'),
            'consigneeAddress.contact_name.required' => Helper::trans('outbound-order.outbound-order-message.contact-name-required'),
            'consigneeAddress.country.string'        => Helper::trans('outbound-order.outbound-order-message.country-string'),
            'consigneeAddress.country.max'           => Helper::trans('outbound-order-transfer-request.messages.form-data-country-max'),
            'consigneeAddress.country.in'            => Helper::trans('outbound-order-transfer-request.messages.form-data-country-in'),
            'consigneeAddress.state.required'        => Helper::trans('outbound-order.outbound-order-message.state-required'),
            'consigneeAddress.city.required'         => Helper::trans('outbound-order.outbound-order-message.city-required'),
            'consigneeAddress.street1.required'      => Helper::trans('outbound-order.outbound-order-message.street1-required'),
            'consigneeAddress.postal_code.required'  => Helper::trans('outbound-order.outbound-order-message.postal-code-required'),
            'shippingChannelKey.required'            => Helper::trans('outbound-order.outbound-order-message.shipping-channel-required'),
            'items.required'                         => Helper::trans('outbound-order.outbound-order-message.items-required'),
            'items.*.commodityId.required'           => Helper::trans('outbound-order.outbound-order-message.commodity-id-required'),
            'items.*.commodityId.regex'              => Helper::trans('outbound-order.outbound-order-message.commodity-id-regex'),
            'items.*.count.required'                 => Helper::trans('outbound-order.outbound-order-message.count-required'),
            'items.*.count.integer'                  => Helper::trans('outbound-order.outbound-order-message.count-integer'),
            'warehouseId.integer'                    => Helper::trans('outbound-order.outbound-order-message.warehouse-id-integer'),
            'warehouseId.min'                        => Helper::trans('outbound-order.outbound-order-message.warehouse-id-min'),
            'warehouseId.required'                   => GeneralParameterValidationParams::validateWarehouseIdBigRequired()['message']['warehouseId.required'],
            'erpOrderId.required' => Helper::trans('outbound-order.messages.erp-order-id-required'),
            'erpOrderId.string'  => Helper::trans('outbound-order.messages.erp-order-id-string'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

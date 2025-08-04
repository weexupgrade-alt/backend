<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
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

            'formData.shipFrom'             => 'nullable|array',
            'formData.shipFrom.phone'       => 'nullable|string',
            'formData.shipFrom.contactName' => 'nullable|string',

            'formData.billThirdParty'                          => 'nullable|array',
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
            'warehouseId' =>
                GeneralParameterValidationParams::validateWarehouseIdBigRequired()['rule']['warehouseId'],
            'erpOrderId' => 'required|string',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'items.array'                                             => Helper::trans('outbound-order-bill-to-third.messages.items-array'),
            'items.*.commodityId.required'                            => Helper::trans('outbound-order-bill-to-third.messages.items-commodity-id-required'),
            'items.*.commodityId.regex'                               => Helper::trans('outbound-order-bill-to-third.messages.items-commodity-id-regex'),
            'items.*.count.integer'                                   => Helper::trans('outbound-order-bill-to-third.messages.items-count-integer'),
            'items.*.count.required'                                  => Helper::trans('outbound-order-bill-to-third.messages.items-count-required'),
            'packageType.in'                                          => Helper::trans('outbound-order-bill-to-third.messages.package-type-in'),
            'formData.required'                                       => Helper::trans('outbound-order-bill-to-third.messages.form-data-required'),
            'formData.array'                                          => Helper::trans('outbound-order-bill-to-third.messages.form-data-array'),
            'formData.shipFrom.array'                                 => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-from-array'),
            'formData.shipFrom.contactName.string'                    => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-from-contact-name-string'),
            'formData.shipFrom.phone.string'                          => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-from-phone-string'),
            'formData.reference_1.string'                             => Helper::trans('outbound-order-bill-to-third.messages.form-data-reference-1-string'),
            'formData.reference_2.string'                             => Helper::trans('outbound-order-bill-to-third.messages.form-data-reference-2-string'),
            'formData.shippingChannelKey.required'                    => Helper::trans('outbound-order-bill-to-third.messages.form-data-shipping-channel-key-required'),
            'formData.shippingChannelKey.string'                      => Helper::trans('outbound-order-bill-to-third.messages.form-data-shipping-channel-key-string'),
            'formData.billThirdParty.required'                        => Helper::trans('outbound-order-bill-to-third.messages.form-data-bill-third-party-required'),
            'formData.billThirdParty.array'                           => Helper::trans('outbound-order-bill-to-third.messages.form-data-bill-third-party-array'),
            'formData.billThirdParty.billThirdPartyAccount.string'    => Helper::trans('outbound-order-bill-to-third.messages.form-data-bill-third-party-account-string'),
            'formData.billThirdParty.billThirdPartyPostalCode.string' => Helper::trans('outbound-order-bill-to-third.messages.form-data-bill-third-party-postal-code-string'),
            'formData.shipTo.required'                                => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-required'),
            'formData.shipTo.array'                                   => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-array'),
            'formData.shipTo.contactName.required'                    => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-contact-name-required'),
            'formData.shipTo.contactName.string'                      => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-contact-name-string'),
            'formData.shipTo.phone.string'                            => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-phone-string'),
            'formData.shipTo.email.string'                            => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-email-string'),
            'formData.shipTo.street1.string'                          => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-street1-string'),
            'formData.shipTo.street2.string'                          => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-street2-string'),
            'formData.shipTo.country.required'                        => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-country-required'),
            'formData.shipTo.country.string'                          => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-country-string'),
            'formData.shipTo.state.required'                          => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-state-required'),
            'formData.shipTo.state.string'                            => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-state-string'),
            'formData.shipTo.city.required'                           => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-city-required'),
            'formData.shipTo.city.string'                             => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-city-string'),
            'formData.shipTo.postalCode.required'                     => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-postal-code-required'),
            'formData.shipTo.postalCode.string'                       => Helper::trans('outbound-order-bill-to-third.messages.form-data-ship-to-postal-code-string'),
            'warehouseId.integer'                                     => Helper::trans('outbound-order-bill-to-third.messages.warehouse-id-integer'),
            'warehouseId.min'                                         => Helper::trans('outbound-order-bill-to-third.messages.warehouse-id-min'),
            'warehouseId.required'          =>
                GeneralParameterValidationParams::validateWarehouseIdBigRequired()['message']['warehouseId.required'],
            'packingSlipFileBase64.string'                            => Helper::trans('outbound-order-bill-to-third.messages.packing-slip-file-base64-string'),
            'erpOrderId.required' => Helper::trans('outbound-order.messages.erp-order-id-required'),
            'erpOrderId.string'  => Helper::trans('outbound-order.messages.erp-order-id-string'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

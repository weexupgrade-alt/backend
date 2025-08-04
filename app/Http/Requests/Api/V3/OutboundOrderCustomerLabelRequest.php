<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\OutboundOrder;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class OutboundOrderCustomerLabelRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return array_merge([
            'items'                => 'required|array',
            'items.*.commodityId'  => 'required|string|regex:/^\d+$/',
            'items.*.count'        => 'required|integer',
            'labelImageFileBase64' => [
                'required',
                'string',
                new ValidBase64(
                    ['jpg', 'jpeg', 'gif', 'bmp', 'png', 'pdf'],
                    Helper::trans('outbound-order-customer-label.invalid-base64-image')
                )
            ],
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
            'trackingNumber'       => 'required|string',
            'packageType'          => 'in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX, OutboundOrder::PACKAGE_TYPE_NULL
                    ]
            ),
            'reference1'           => 'string',
            'warehouseId'          =>
                GeneralParameterValidationParams::validateWarehouseIdBigRequired()['rule']['warehouseId'],
            'erpOrderId' => 'required|string',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'items.required'                => Helper::trans('outbound-order-customer-label.items-required'),
            'items.array'                   => Helper::trans('outbound-order-customer-label.items-array'),
            'items.*.commodityId.required'  => Helper::trans('outbound-order-customer-label.commodity-id-required'),
            'items.*.commodityId.string'    => Helper::trans('outbound-order-customer-label.commodity-id-string'),
            'items.*.commodityId.regex'     => Helper::trans('outbound-order-customer-label.commodity-id-string'),
            'items.*.count.required'        => Helper::trans('outbound-order-customer-label.count-required'),
            'items.*.count.integer'         => Helper::trans('outbound-order-customer-label.count-integer'),
            'labelImageFileBase64.required' => Helper::trans('outbound-order-customer-label.label-image-required'),
            'labelImageFileBase64.string'   => Helper::trans('outbound-order-customer-label.label-image-string'),
            'labelImageFileBase64.regex'    => Helper::trans('outbound-order-customer-label.label-image-string'),
            'packingSlipFileBase64.string'  => Helper::trans('outbound-order-customer-label.packing-slip-string'),
            'trackingNumber.required'       => Helper::trans('outbound-order-customer-label.tracking-number-required'),
            'trackingNumber.string'         => Helper::trans('outbound-order-customer-label.tracking-number-string'),
            'packageType.in'                => Helper::trans('outbound-order-customer-label.package-type-in'),
            'reference1.string'             => Helper::trans('outbound-order-customer-label.reference1-string'),
            'warehouseId.required'          =>
                GeneralParameterValidationParams::validateWarehouseIdBigRequired()['message']['warehouseId.required'],
            'erpOrderId.required' => Helper::trans('outbound-order.messages.erp-order-id-required'),
            'erpOrderId.string'  => Helper::trans('outbound-order.messages.erp-order-id-string'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

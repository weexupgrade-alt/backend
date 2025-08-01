<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class OutboundOrderTransferRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return array_merge([
            'isTransport'         => 'required|boolean',// 是否转运 非转运｜转运
            'erpOrderId'         => 'required|string',// 是否转运 非转运｜转运
            // 发货单 非转运 isTransport = false 的时候为必填
            'commodityItems'      => 'required_if:isTransport,false|array',
            'commodityItems.*.commodityId' => 'required|string|regex:/^\d+$/',// 商品ID
            'commodityItems.*.count'       => 'required|integer|min:1',// 商品数量
            //newBarcodes  产品新条码集合
            'commodityItems.*.newBarcodes'       => 'required|array',
            'commodityItems.*.newBarcodes.*.newBarcode' => 'required|regex:/^[a-zA-Z\pN_-]+$/u|max:35|min:5',//产品新条码
            'commodityItems.*.newBarcodes.*.count' => 'required|integer|min:1',//新条码数量

            // 发货单转运 isTransport = true 的时候为必填
            'boxItems'             => 'required_if:isTransport,true|array',
            'boxItems.*.boxId'     => 'required|string|regex:/^\d+$/', // 箱子主键ID
            'boxItems.*.entryId'     => 'required|string',// ANS 编码

            // 发货信息
            'formData'             => 'required|array',
            'formData.warehouseName' => 'nullable|string', // 仓库名称
            'formData.warehouseCode' => 'nullable|string', // 仓库编码
            'formData.thirdPartOrderId' => 'nullable|string', // 订单号
            'formData.street1' => 'nullable|string', // 收货地址1
            'formData.street2' => 'nullable|string', // 收货地址2
            'formData.country' => 'required|string', // 国家
            'formData.state' => 'nullable|string', // 收货州
            'formData.city' => 'nullable|string', // 收货城市
            'formData.postalCode' => 'nullable|string', // 收货邮编
            'formData.subBoxType' => 'nullable|boolean', // 是否混合sku分箱 默认 false
            'formData.reference' => 'nullable|string', // 备注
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
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'isTransport.required' =>
                Helper::trans('outbound-order-transfer-request.messages.is-transport-required'),
            'isTransport.boolean' =>
                Helper::trans('outbound-order-transfer-request.messages.is-transport-boolean'),

            'commodityItems.required_if' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-required'),
            'commodityItems.array' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-array'),

            'commodityItems.*.commodityId.required' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-commodity-id-required'),
            'commodityItems.*.commodityId.regex' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-commodity-id-regex'),

            'commodityItems.*.count.required' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-count-required'),
            'commodityItems.*.count.integer' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-count-integer'),
            'commodityItems.*.count.min' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-count-min'),

            'commodityItems.*.newBarcodes.required' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-required'),
            'commodityItems.*.newBarcodes.array' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-array'),
            'commodityItems.*.newBarcodes.*.newBarcode.required' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-new-barcode-required'),
            'commodityItems.*.newBarcodes.*.newBarcode.regex' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-new-barcode-regex'),
            'commodityItems.*.newBarcodes.*.newBarcode.max' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-new-barcode-max'),
            'commodityItems.*.newBarcodes.*.newBarcode.min' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-new-barcode-min'),

            'commodityItems.*.newBarcodes.*.count.required' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-count-required'),
            'commodityItems.*.newBarcodes.*.count.integer' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-count-integer'),
            'commodityItems.*.newBarcodes.*.count.min' =>
                Helper::trans('outbound-order-transfer-request.messages.commodity-items-new-barcodes-count-min'),

            'boxItems.required_if' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-required'),
            'boxItems.array' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-array'),
            'boxItems.*.boxId.required' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-box-id-required'),
            'boxItems.*.boxId.string' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-box-id-string'),
            'boxItems.*.boxId.regex' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-box-id-regex'),
            'boxItems.*.entryId.required' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-entry-id-required'),
            'boxItems.*.entryId.string' =>
                Helper::trans('outbound-order-transfer-request.messages.box-items-entry-id-string'),

            'formData.required' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-required'),
            'formData.array' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-array'),
            'formData.warehouseName.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-warehouse-name-string'),
            'formData.warehouseCode.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-warehouse-code-string'),
            'formData.thirdPartOrderId.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-third-part-order-id-string'),
            'formData.street1.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-street1-string'),
            'formData.street2.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-street2-string'),
            'formData.country.required' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-country-required'),
            'formData.country.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-country-string'),
            'formData.state.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-state-string'),
            'formData.city.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-city-string'),
            'formData.postalCode.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-postal-code-string'),
            'formData.subBoxType.boolean' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-sub-box-type-boolean'),
            'formData.reference.string' =>
                Helper::trans('outbound-order-transfer-request.messages.form-data-reference-string'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

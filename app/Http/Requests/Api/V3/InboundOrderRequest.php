<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\InboundOrder;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InboundOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return array_merge([
            'isOfficialShipper'           => 'required|boolean',
            'isTransport'                 => 'required|boolean',
            //partly:散卡 express:快递 full:整柜
            'entryType'                   => 'required|string|in:partly,express,full',
            'trackingNumber'              => 'nullable|string',
            'remark'                      => 'nullable|string',
            'commercialInvoiceFileBase64' => [
                'required_if:isOfficialShipper,true',
                'string',
                new ValidBase64(['xlsx', 'xls'], Helper::trans('inbound-order.rules.commercial-invoice-base64-format'))
            ],
            'customsFileBase64'           => [
                'required_if:isOfficialShipper,true',
                'string',
                new ValidBase64(['xlsx', 'xls'], Helper::trans('inbound-order.rules.customs-file-base64-format'))
            ],
            'packingListFileBase64'       => [
                'required_if:isOfficialShipper,true',
                'string',
                new ValidBase64(['xlsx', 'xls'], Helper::trans('inbound-order.rules.packing-list-base64-format'))
            ],
            'boxes'                       => 'required|array',
            'boxes.*.boxId'               => 'required|integer|regex:' . GeneralParameterValidationParams::validateInboundBoxIdRequired()['rule'],
            'boxes.*.items'               => 'required|array',
            'boxes.*.items.*.commodityId' => 'required|string|regex:/^\d+$/',
            'boxes.*.items.*.count'       => 'required|integer|min:1',
            'warehouseId'                 => GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'loadType'               => [
                'nullable',
                'string',
                'required_if:entryType,full',
                Rule::in([
                    InboundOrder::LOAD_TYPE_FLOOR,
                    InboundOrder::LOAD_TYPE_PALLET
                ]),
            ],
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'isOfficialShipper.required'              => Helper::trans('inbound-order.rules.is-official-shipper-required'),
            'isOfficialShipper.boolean'               => Helper::trans('inbound-order.rules.is-official-shipper-boolean'),
            'isTransport.required'                    => Helper::trans('inbound-order.rules.is-transport-required'),
            'isTransport.boolean'                     => Helper::trans('inbound-order.rules.is-transport-boolean'),
            'entryType.required'                      => Helper::trans('inbound-order.rules.entry-type-required'),
            'entryType.string'                        => Helper::trans('inbound-order.rules.entry-type-string'),
            'entryType.in'                            => Helper::trans('inbound-order.rules.entry-type-in'),
            'trackingNumber.string'                   => Helper::trans('inbound-order.rules.tracking-number-string'),
            'remark.string'                           => Helper::trans('inbound-order.rules.remark-string'),
            'commercialInvoiceFileBase64.required_if' => Helper::trans('inbound-order.rules.commercial-invoice-required-if'),
            'commercialInvoiceFileBase64.string'      => Helper::trans('inbound-order.rules.commercial-invoice-string'),
            'commercialInvoiceFileBase64.regex'       => Helper::trans('inbound-order.rules.commercial-invoice-regex'),
            'customsFileBase64.required_if'           => Helper::trans('inbound-order.rules.customs-file-required-if'),
            'customsFileBase64.string'                => Helper::trans('inbound-order.rules.customs-file-string'),
            'customsFileBase64.regex'                 => Helper::trans('inbound-order.rules.customs-file-regex'),
            'packingListFileBase64.required_if'       => Helper::trans('inbound-order.rules.packing-list-required-if'),
            'packingListFileBase64.string'            => Helper::trans('inbound-order.rules.packing-list-string'),
            'packingListFileBase64.regex'             => Helper::trans('inbound-order.rules.packing-list-regex'),
            'boxes.required'                          => Helper::trans('inbound-order.rules.boxes-required'),
            'boxes.array'                             => Helper::trans('inbound-order.rules.boxes-array'),
            'boxes.*.boxId.required'                  => Helper::trans('inbound-order.rules.box-id-required'),
            'boxes.*.boxId.integer'                   => Helper::trans('inbound-order.rules.box-id-integer'),
            'boxes.*.boxId.regex'                     => GeneralParameterValidationParams::validateInboundBoxIdRequired()['message'],
            'boxes.*.items.required'                  => Helper::trans('inbound-order.rules.items-required'),
            'boxes.*.items.array'                     => Helper::trans('inbound-order.rules.items-array'),
            'boxes.*.items.*.commodityId.required'    => Helper::trans('inbound-order.rules.commodity-id-required'),
            'boxes.*.items.*.commodityId.regex'       => Helper::trans('inbound-order.rules.commodity-id-regex'),
            'boxes.*.items.*.commodityId.string'      => Helper::trans('inbound-order.rules.commodity-id-string'),
            'boxes.*.items.*.count.required'          => Helper::trans('inbound-order.rules.count-required'),
            'boxes.*.items.*.count.integer'           => Helper::trans('inbound-order.rules.count-integer'),
            'boxes.*.items.*.count.min'               => Helper::trans('inbound-order.rules.count-min'),
            'warehouseId.integer'                     => Helper::trans('inbound-order.rules.warehouse-id-integer'),
            'warehouseId.min'                         => Helper::trans('inbound-order.rules.warehouse-id-min'),
            'loadType.required_if'                    => Helper::trans('inbound-order.rules.load-type-required-if'),
            'loadType.in'                             => Helper::trans('inbound-order.rules.load-type-in'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

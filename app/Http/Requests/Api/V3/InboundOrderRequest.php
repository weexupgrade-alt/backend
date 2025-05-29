<?php

namespace App\Http\Requests\Api\V3;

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
                new ValidBase64(['xlsx', 'xls'], '商业发票必须是 xlsx或xls 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）')
            ],
            'customsFileBase64'           => [
                'required_if:isOfficialShipper,true',
                'string',
                new ValidBase64(['xlsx', 'xls'], '海关文件必须是 xlsx或xls 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）')
            ],
            'packingListFileBase64'       => [
                'required_if:isOfficialShipper,true',
                'string',
                new ValidBase64(['xlsx', 'xls'], '装箱单必须是 xlsx或xls 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）')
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
            'isOfficialShipper.required'              => '是否至美通承运必需填写',
            'isOfficialShipper.boolean'               => '是否至美通承运必需是布尔值',
            'isTransport.required'                    => '是否转运必需填写',
            'isTransport.boolean'                     => '是否转运必需是布尔值',
            'entryType.required'                      => '发货类型必需填写',
            'entryType.string'                        => '发货类型必需是字符串',
            'entryType.in'                            => '发货类型必需是partly,express,full',
            'trackingNumber.string'                   => '运单号或柜号必需是字符串',
            'remark.string'                           => '备注必需是字符串',
            'commercialInvoiceFileBase64.required_if' => '至美通承运必需提供商业发票',
            'commercialInvoiceFileBase64.string'      => '商业发票必需是字符串',
            'commercialInvoiceFileBase64.regex'       => '商业发票必需是base64编码',
            'customsFileBase64.required_if'           => '至美通承运必需提供海关文件',
            'customsFileBase64.string'                => '海关文件必需是字符串',
            'customsFileBase64.regex'                 => '海关文件必需是base64编码',
            'packingListFileBase64.required_if'       => '至美通承运必需提供装箱单',
            'packingListFileBase64.string'            => '装箱单必需是字符串',
            'packingListFileBase64.regex'             => '装箱单必需是base64编码',
            'boxes.required'                          => '箱子必需填写',
            'boxes.array'                             => '箱子必需是数组',
            'boxes.*.boxId.required'                  => '箱子ID必需填写',
            'boxes.*.boxId.integer'                   => '箱子ID必需是整数',
            'boxes.*.boxId.regex'                     => GeneralParameterValidationParams::validateInboundBoxIdRequired()['message'],
            'boxes.*.items.required'                  => '箱子产品必需填写',
            'boxes.*.items.array'                     => '箱子产品必需是数组',
            'boxes.*.items.*.commodityId.required'    => '产品ID必传',
            'boxes.*.items.*.commodityId.regex'       => '产品ID格式错误',
            'boxes.*.items.*.commodityId.string'      => '产品ID格式错误',
            'boxes.*.items.*.count.required'          => '产品数量必传',
            'boxes.*.items.*.count.integer'           => '产品数量必须是整数',
            'boxes.*.items.*.count.min'               => '产品数量不能小于1',
            'warehouseId.integer'                     => '仓库ID必须是整数',
            'warehouseId.min'                         => '仓库ID必须大于0',
            'loadType.required_if'                    => '发货类型为「整柜」时，装载类型必填',
            'loadType.in'                             => '选定的装载类型是无效的',
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

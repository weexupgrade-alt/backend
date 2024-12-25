<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class InboundOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'erpName'                     => ['required', 'string', new ERPSupportedValidation()],
            'isOfficialShipper'           => 'required|boolean',
            'isTransport'                 => 'required|boolean',
            //partly:散卡 express:快递 full:整柜
            'entryType'                   => 'required|string|in:partly,express,full',
            'trackingNumber'              => 'string|nullable',
            'remark'                      => 'string|nullable',
            'commercialInvoiceFileBase64' => 'required_if:isOfficialShipper,true|string|regex:/^[a-zA-Z0-9\/\r\n+]+=*$/',
            'customsFileBase64'           => 'required_if:isOfficialShipper,true|string|regex:/^[a-zA-Z0-9\/\r\n+]+=*$/',
            'packingListFileBase64'       => 'required_if:isOfficialShipper,true|string|regex:/^[a-zA-Z0-9\/\r\n+]+=*$/',
            'boxes'                       => 'required|array',
            'boxes.*.boxId'               => 'required|integer',
            'boxes.*.items'               => 'required|array',
            'boxes.*.items.*.commodityId' => 'required|integer',
            'boxes.*.items.*.count'       => 'required|integer|min:1',
            'warehouseId'                 =>
                GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
        ];
    }

    public function messages(): array
    {
        return [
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
            'customsFileBase64.required_if'           => '至美通承运必需提供报关文件',
            'customsFileBase64.string'                => '报关文件必需是字符串',
            'customsFileBase64.regex'                 => '报关文件必需是base64编码',
            'packingListFileBase64.required_if'       => '至美通承运必需提供装箱单',
            'packingListFileBase64.string'            => '装箱单必需是字符串',
            'packingListFileBase64.regex'             => '装箱单必需是base64编码',
            'erpName.required'                        => 'ERP名称必需填写',
            'erpName.string'                          => 'ERP名称必需是字符串',
            'boxes.required'                          => '箱子必需填写',
            'boxes.array'                             => '箱子必需是数组',
            'boxes.*.boxId.required'                  => '箱子ID必需填写',
            'boxes.*.boxId.integer'                   => '箱子ID必需是整数',
            'boxes.*.items.required'                  => '箱子产品必需填写',
            'boxes.*.items.array'                     => '箱子产品必需是数组',
            'boxes.*.items.*.commodityId.required'    => '产品ID必传',
            'boxes.*.items.*.commodityId.integer'     => '产品ID必须是整数',
            'boxes.*.items.*.count.required'          => '产品数量必传',
            'boxes.*.items.*.count.integer'           => '产品数量必须是整数',
            'boxes.*.items.*.count.min'               => '产品数量不能小于1',
            'warehouseId.integer'                     => '仓库ID必须是整数',
            'warehouseId.min'                         => '仓库ID必须大于0',
        ];
    }
}

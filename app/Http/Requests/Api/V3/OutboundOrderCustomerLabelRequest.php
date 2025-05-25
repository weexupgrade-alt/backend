<?php

namespace App\Http\Requests\Api\V3;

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
                    '标签图片必须是 jpg、jpeg、gif、bmp、png 或 pdf 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）'
                )
            ],
            'packingSlipFileBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['jpg', 'jpeg', 'gif', 'bmp', 'png', 'pdf'],
                    '箱唛图片必须是 jpg、jpeg、gif、bmp、png 或 pdf 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）'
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
                GeneralParameterValidationParams::validateWarehouseIdBig()['rule']['warehouseId'],
            'erpOrderId' => 'nullable|string',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'items.required'                => '产品不能为空',
            'items.array'                   => '产品格式错误',
            'items.*.commodityId.required'  => '产品ID不能为空',
            'items.*.commodityId.string'    => '产品ID格式错误',
            'items.*.commodityId.regex'     => '产品ID格式错误',
            'items.*.count.required'        => '产品数量不能为空',
            'items.*.count.integer'         => '产品数量格式错误',
            'labelImageFileBase64.required' => '标签图片不能为空',
            'labelImageFileBase64.string'   => '标签图片格式错误',
            'labelImageFileBase64.regex'    => '标签图片格式错误',
            'packingSlipFileBase64.string'  => '箱唛格式错误',
            'trackingNumber.required'       => '运单号不能为空',
            'trackingNumber.string'         => '运单号格式错误',
            'packageType.in'                => '包材类型格式错误',
            'reference1.string'             => '参考1格式错误',
            'warehouseId.required'          =>
                GeneralParameterValidationParams::validateWarehouseIdBig()['message'],
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}

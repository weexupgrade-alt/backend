<?php

namespace App\Http\Requests\Api\V3;

use App\OutboundOrder;
use App\Rules\ERPSupportedValidation;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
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
            'items.*.commodityId'  => 'required|integer',
            'items.*.count'        => 'required|integer',
            'labelImageFileBase64' => 'required|string|regex:/^data:image\/\w+;base64/',
            'packingSlipFileBase64' => 'nullable|string',
            'trackingNumber'       => 'required|string',
            'packageType'          => 'string|in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX
                    ]
            ),
            'reference1'           => 'string',
            'warehouseId'          =>
                GeneralParameterValidationParams::$validateWarehouseIdBig['rule']['warehouseId'],
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'items.required'                => '产品不能为空',
            'items.array'                   => '产品格式错误',
            'items.*.commodityId.required'  => '产品id不能为空',
            'items.*.commodityId.integer'   => '产品id格式错误',
            'items.*.count.required'        => '产品数量不能为空',
            'items.*.count.integer'         => '产品数量格式错误',
            'labelImageFileBase64.required' => '标签图片不能为空',
            'labelImageFileBase64.string'   => '标签图片格式错误',
            'labelImageFileBase64.regex'    => '标签图片格式错误',
            'packingSlipFileBase64.string'  => '箱唛格式错误',
            'trackingNumber.required'       => '运单号不能为空',
            'trackingNumber.string'         => '运单号格式错误',
            'packageType.string'            => '包材类型格式错误',
            'packageType.in'                => '包材类型格式错误',
            'reference1.string'             => '参考1格式错误',
            'warehouseId.required'          =>
                GeneralParameterValidationParams::$validateWarehouseIdBig['message'],
        ], GeneralParameterValidationParams::$validateErpNameMessage);
    }
}

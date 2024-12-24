<?php

namespace App\Http\Requests\Api\V3;

use App\OutboundOrder;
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
        return [
            'erpName'                      => 'required|string',
            'boxes'                        => 'required|array',
            'boxes.*.boxId'                => 'required|int',
            'boxes.*.items'                => 'required|array',
            'boxes.*.items.*.commodityId'  => 'required|integer',
            'boxes.*.items.*.count'        => 'required|integer',
            'boxes.*.labelImageFileBase64' => 'required|string',
            'boxes.*.trackingNumber'       => 'required|string',
            'boxes.*.packageType'          => 'string|in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX
                    ]
            ),
            'deliveries'                   => 'required|array',
            'deliveries.reference1'        => 'string',
            'warehouseId'                  => 'required|integer|max:999999999999999999',
        ];
    }

    public function messages(): array
    {
        return [
            'boxes.required'                        => '箱子必填',
            'boxes.array'                           => '箱子必须是数组',
            'boxes.*.boxId.required'                  => '箱子id必填',
            'boxes.*.boxId.integer'                   => '箱子id必须是整数',
            'boxes.*.items.required'                => '箱子商品必填',
            'boxes.*.items.array'                   => '箱子商品必须是数组',
            'boxes.*.items.*.commodityId.required'  => '箱子商品id必填',
            'boxes.*.items.*.commodityId.integer'    => '箱子商品id必须是字符串',
            'boxes.*.items.*.count.integer'         => '箱子商品数量必须是整数',
            'boxes.*.items.*.count.required'        => '箱子商品数量必填',
            'boxes.*.labelImageFileBase64.required' => '箱子标签图片必填',
            'boxes.*.labelImageFileBase64.string'   => '箱子标签图片必须是字符串',
            'boxes.*.trackingNumber.required'       => '箱子追踪号必填',
            'boxes.*.trackingNumber.string'         => '箱子追踪号必须是字符串',
            'boxes.*.packageType.required'          => '箱子包材类型必填',
            'boxes.*.packageType.string'            => '箱子包材类型必须是字符串',
            'boxes.*.packageType.in'                => '箱子包材类型不合法',
            'deliveries.required'                   => '发货信息必填',
            'deliveries.reference1.string'          => '发货信息参考号必须是字符串',
            'warehouseId.required'                  => '仓库id必填',
            'warehouseId.max'                       => '仓库id最大长度不能超过999999999999999999',
            'erpName.required'                      => 'ERP名称必填',
            'erpName.string'                        => 'ERP名称必须是字符串',
        ];
    }
}

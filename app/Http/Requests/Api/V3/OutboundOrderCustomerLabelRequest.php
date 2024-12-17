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
            'boxes'                  => 'required|array',
            'boxes.*.items'          => 'required|array',
            'boxes.*.items.*.id'     => 'required|string',
            'boxes.*.items.*.count'  => 'required|integer',
            //base64
            'boxes.*.labelImageFile' => 'required|string',
            'boxes.*.trackingNo'     => 'required|string',
            'boxes.*.packageType'    => 'required|string|in:' . implode(
                ',',
                [
                        OutboundOrder::PACKAGE_TYPE_CUSTOM,
                        OutboundOrder::PACKAGE_TYPE_PLASTIC,
                        OutboundOrder::PACKAGE_TYPE_BUBBLE,
                        OutboundOrder::PACKAGE_TYPE_BOX
                    ]
            ),
            'deliveries'             => 'required|array',
            'deliveries.reference1'  => 'string',
            'warehouseId'            => 'required|max:999999999999999999',
            'erpName'                => 'required|string',
        ];
    }

    public function messages(): array
    {
        return [
            'boxes.required'                  => '箱子必填',
            'boxes.array'                     => '箱子必须是数组',
            'boxes.*.items.required'          => '箱子商品必填',
            'boxes.*.items.array'             => '箱子商品必须是数组',
            'boxes.*.items.*.id.required'     => '箱子商品id必填',
            'boxes.*.items.*.id.string'       => '箱子商品id必须是字符串',
            'boxes.*.items.*.count.integer'   => '箱子商品数量必须是整数',
            'boxes.*.items.*.count.required'  => '箱子商品数量必填',
            'boxes.*.labelImageFile.required' => '箱子标签图片必填',
            'boxes.*.tracking_no.required'    => '箱子追踪号必填',
            'boxes.*.packageType.required'    => '箱子包材类型必填',
            'boxes.*.packageType.string'      => '箱子包材类型必须是字符串',
            'boxes.*.packageType.in'          => '箱子包材类型不合法',
            'deliveries.required'             => '发货信息必填',
            'deliveries.reference1.string'    => '发货信息参考号必须是字符串',
            'warehouseId.required'            => '仓库id必填',
            'warehouseId.max'                 => '仓库id最大长度不能超过999999999999999999',
            'erpName.required'                => 'ERP名称必填',
        ];
    }
}

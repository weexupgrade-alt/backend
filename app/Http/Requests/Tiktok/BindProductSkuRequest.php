<?php

namespace App\Http\Requests\Tiktok;

use Illuminate\Foundation\Http\FormRequest;

class BindProductSkuRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'shop_id' => 'required|string',
            'third_party_product_id' => 'required|string',
            'third_party_sku_id' => 'required|string',
            'third_party_seller_sku' => 'required|string',
            'local_sku_id' => 'required|string',
            'local_seller_sku' => 'required|string'
        ];
    }

    /**
     * 自定义验证消息
     */
    public function messages(): array
    {
        return [
            'shop_id.required' => '店铺ID不能为空',
            'third_party_product_id.required' => '第三方商品ID不能为空',
            'third_party_sku_id.required' => '第三方SKU ID不能为空',
            'third_party_seller_sku.required' => '第三方商家SKU不能为空',
            'local_sku_id.required' => '本地商品SKU ID不能为空',
            'local_sku_id.exists' => '指定的本地商品不存在',
            'local_seller_sku.required' => '本地商家SKU不能为空'
        ];
    }
}

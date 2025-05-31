<?php

namespace App\Http\Requests\Tiktok;

use App\Helper;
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
            'shop_id.required' => Helper::trans('tiktok.bind-product-sku.shop-id-required'),
            'third_party_product_id.required' => Helper::trans('tiktok.bind-product-sku.third-party-product-id-required'),
            'third_party_sku_id.required' => Helper::trans('tiktok.bind-product-sku.third-party-sku-id-required'),
            'local_sku_id.required' => Helper::trans('tiktok.bind-product-sku.local-sku-id-required'),
            'local_sku_id.exists' => Helper::trans('tiktok.bind-product-sku.local-sku-not-exist'),
            'local_seller_sku.required' => Helper::trans('tiktok.bind-product-sku.local-seller-sku-required')
        ];
    }
}

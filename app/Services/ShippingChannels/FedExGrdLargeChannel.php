<?php

namespace App\Services\ShippingChannels;

use App\ShippingChannel;

class FedExGrdLargeChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        // 是否收取旺季住宅地址收费
        $attributes['support_residential_extra_price'] = 'true';
        // delivery 下的 box 的 label_image_url 有值时，不允许修改地址
        $attributes['cant_change_address_when_box_label_not_null'] = true;
        //  平台自提（直连）三方账号是否必填
        $attributes['bill_third_party_account_required'] = true;
        // 是否自动获取 label
        $attributes['is_auto_get_lable'] = true;
        // 获取 label image 时是否裁剪图片
        $attributes['resize_when_get_label_image'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }
}

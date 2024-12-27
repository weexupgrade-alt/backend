<?php

namespace App\Services\ShippingChannels;

use App\ReturnOrder;
use App\ShippingChannel;
use App\ShippingOrderInterface;

class UpsGrdChannel extends ShippingChannel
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
        // 是否为 api 设置 bill thrid party 信息
        $attributes['set_bill_third_party_in_api'] = true;
        // 是否支持退件
        $attributes['support_return_order'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    public function getShippingPrice(ShippingOrderInterface $order)
    {
        $shippingCharge = parent::getShippingPrice($order);

        // 使用 UPS Ground 渠道退件 价格固定加 1.5
        $class = get_class($order);
        if (ReturnOrder::class == $class || strpos($class, 'ReturnOrder') !== false) {
            $shippingCharge += 1.5;
        }

        return $shippingCharge;
    }
}

<?php

namespace App\Services\ShippingChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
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
        // 是否自动获取 label
        $attributes['is_auto_get_lable'] = true;
        // 获取 label image 时是否裁剪图片
        $attributes['resize_when_get_label_image'] = true;

        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * 验证第三方账号
     * @return bool
     */
    public function validateThirdPartyAccount(OutboundOrder|BulkOutboundOrder $order): bool
    {
        if ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
            if (!$order->bill_third_party_account || !$order->bill_third_party_postal_code) {
                throw new LogicException('bill third party account required.');
            }
            return true;
        }

        return true;
    }
}

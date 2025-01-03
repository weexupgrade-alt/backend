<?php

namespace App\Services\ShippingChannels;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\ShippingChannel;

class FedExGrdLargeChannel extends ShippingChannel
{
    protected $attributes;

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置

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

    /**
     * 是否允许修改地址
     * 默认允许，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canChangeAddress(OutboundOrderDelivery $delivery): bool
    {
        foreach ($delivery->boxes as $box) {
            if ($box->label_image_url) {
                return false;
            }
        }

        return true;
    }

    /**
     * 是否自动获取 label
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isAutoGetLable(): bool
    {
        return true;
    }

    /**
     * 获取 label image 时是否裁剪图片
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isResizeWhenGetLabelImage(): bool
    {
        return true;
    }

    /**
     * 获取住宅地址旺季附加费收费金额
     * @return mixed
     */
    public function getResidentialExtraPrice()
    {
        return $this->getAttribute('residential_extra_price');
    }
}

<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;
use App\Exceptions\LogicException;

class DirectOrder extends OutboundOrder implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'outbound_orders';
    protected $morphClass = OutboundOrder::class;

    public static function getOrderIdPrefix()
    {
        return 'V';
    }

    public function beforeConfirm()
    {
        $this->validateShippingChannel();
        $this->getLabel();
    }

    public function validateShippingChannel($throw = true, $scanParams = null)
    {
        if (is_null($this->shipping_channel_key)) {
            throw new LogicException(__("exceptions.shipping-channel-required"));
        }

        $shippingChannel = $this->getShippingChannel();

        if (
            !$shippingChannel->canUseChannel($this->order_type, $this->user_id)
        ) {
            throw new LogicException(__('invalid-shipping-channel', [
                'key' => $this->shipping_channel_key
            ]));
        }

        if ($shippingChannel->getAttribute('use_remote_zone') == 'true') {
            $codeList = config('shipping.remote_area_zone');
            $zipCode5 = substr($this->getCustomPostalCode(), 0, 5);
            $zipCode3 = substr($this->getCustomPostalCode(), 0, 3);
            if (in_array($zipCode5, $codeList) || in_array($zipCode3, $codeList)) {
                throw new LogicException(__('invalid-zipcode', [
                    'zipcode' => $this->getCustomPostalCode()
                ]));
            }
        }

        if ($this->hasPriceBeforeLabel()) {
            $this->getShippingPrice();
        }
    }

    public function getMorphClass()
    {
        return $this->morphClass;
    }

    protected function confirmToState()
    {
        return static::STATE_SORTED;
    }

    public function fireConfirmedEvent()
    {
        return;
    }

    public function itemsWeight()
    {
        $shippingChannelKey = $this->shipping_channel_key;

        // 重量单位：g
        if (in_array($shippingChannelKey, static::normalChannelKeys())) {
            return 28;
        } elseif (in_array($shippingChannelKey, static::plusChannelKeys())) {
            return 470;
        } elseif (in_array($shippingChannelKey, static::mixChannelKeys())) {
            $weight = $this->attributes['weight'];
            return $weight;

            // if ($weight && $weight > 0 && $weight < 453.59) {
            //     return $weight * 0.99;
            // } elseif ($weight && $weight > 453.59) {
            //     return 470;
            // }
        }

        return 0;
    }

    public function getOrderType()
    {
        return DirectOrder::class;
    }

    public static function normalChannelKeys()
    {
        return ['ZIPTO_LTWT', 'ZIPTO_EXP', 'FedEx'];
    }

    public static function plusChannelKeys()
    {
        return ['DHL_EC_Expedited_Max', 'ZIPTO_EXP_PLUS', 'ZIPTO_PS'];
    }

    public static function mixChannelKeys()
    {
        return ['ZIPTO_USPS'];
    }

    public static function channelKeys()
    {
        $channels = array_merge(
            static::normalChannelKeys(),
            static::plusChannelKeys(),
            static::mixChannelKeys()
        );
        sort($channels);
        return $channels;
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->order_type = 'direct_order';
        });

        static::addGlobalScope('order_type', function ($builder) {
            $builder->where('order_type', 'direct_order');
        });
    }
}

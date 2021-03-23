<?php

namespace App\Services;

use PHPShopify\ShopifySDK;
use App\ShopifyToken;

class ShopifyService
{
    private $instance;

    public function __construct($user)
    {
        $token = ShopifyToken::where('user_id', $user->id)
            ->orderBy('id', 'desc')
            ->first();

        if (!$token) {
            throw new \App\Http\Exceptions\LogicException('尚未绑定 Shopify');
        }

        $config = [
            'ShopUrl' => $token['shop_url'],
            'AccessToken' => $token['access_token'],
        ];

        $this->instance = ShopifySDK::config($config);
    }

    public function getProducts()
    {
        //TODO query params
        $products = $this->instance->Product->get();

        return $products;
    }

    public function getOrders()
    {
        $orders = $this->instance->Order->get([
            //TODO
            'status' => 'any',
            //TODO paid
            'financial_status' => 'any',
            //TODO unfulfilled or unshipped
            'financial_status' => 'any',

            'created_at_min' => '2021-02-01T16:15:47-04:00',
        ]);

        return $orders;
    }

    public function updateOrder($orderId, $states)
    {
        $states = [
            'fulfillment_status' => 'shipped',
        ];

        return $this->instance->Order($orderId)->put($states);
    }

    public function fulfillment($orderId)
    {
        $states = [
            'fulfillment_status' => 'shipped',
        ];

        return $this->instance
            ->Order($orderId)
            ->Fulfillment()->post(['location_id' => 61598466227, 'shipment_status' => 'confirmed']);
    }
}

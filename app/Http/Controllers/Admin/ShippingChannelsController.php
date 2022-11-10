<?php

namespace App\Http\Controllers\Admin;

use App\ShippingChannel;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class ShippingChannelsController extends Controller
{
    public function index()
    {
        $channelsConfig = config('shipping.channels');
        $channels = [];

        foreach ($channelsConfig as $key => $config) {
            $config['id'] = $key;
            $channels[] = (object) $config;
        }

        return $this->response($channels);
    }

    // 不走权限的渠道列表页
    public function all()
    {
        return $this->index();
    }

    public function edit($key)
    {
        $channel = ShippingChannel::get($key)->toArray();
        return $this->response(compact('channel', 'key'));
    }

    public function update($key, Request $request)
    {
        // $channel = ShippingChannel::get($key);

        // $attributes = $request->only([
        //     'price', 'service_charge_rate',
        //     'fule_rate', 'vol_weight_parameter', 'weight_limit',
        //     'weight_limit_unit', 'height_limit', 'width_limit', 'length_limit',
        //     'dimension_equation', 'dimension_limit', 'dimension_limit_unit', 'disabled'
        // ]);

        // if ($request->hasFile('price_table')) {
        //     $path = $request->file('price_table')->path();
        //     $priceTable = ShippingChannel::readCsv($path);
        //     $attributes['price_table'] = $priceTable;
        // }

        // if ($request->hasFile('zone_table')) {
        //     $path = $request->file('zone_table')->path();
        //     $zoneTable = ShippingChannel::readCsv($path);
        //     $attributes['zone_table'] = $zoneTable;
        // }

        // $channel->updateAttributes($attributes);

        // return $this->response();
    }
}

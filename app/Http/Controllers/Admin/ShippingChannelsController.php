<?php

namespace App\Http\Controllers\Admin;

use App\Setting;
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
        $channel_file = ShippingChannel::get($key)->toArray(); #文件里的配置
        $db_config = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $key); #数据库里的配置
        $db_config = $db_config ?: [];
        $channel_current = collect($channel_file)->replaceRecursive($db_config)->toArray();
        unset($channel_current['api_params']['extra_price_func']);
        return $this->response(compact('channel_file', 'channel_current', 'key'));
    }

    public function update($key, Request $request)
    {
        $data = $request->all();
        $prefix = "shipping-channel-config-";
        Setting::set($prefix . $key, $data);
        return $this->response();
    }
}

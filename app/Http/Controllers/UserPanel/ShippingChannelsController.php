<?php

namespace App\Http\Controllers\UserPanel;

use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserPanel\ShippingChannelsController\QueryRequest;
use App\ShippingChannel;

class ShippingChannelsController extends Controller
{
    public function query(QueryRequest $request)
    {
        $channelKey = $request->input('shipping_channel_key');
        $warehouseId = $request->input('warehouse_id');
        $userId = $request->input('user_id');

        $channel = ShippingChannel::getFromPool($channelKey, $userId, $warehouseId);

        return response()->json($channel->getDataJson(), 200, [], JSON_UNESCAPED_UNICODE);
    }
}

<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\WarehouseBindChannel;
use App\Services\Notify\TemuNotify;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Http\Request;

class ShippingChannelsController extends TemuController
{
    /**
     * 5.1 批量查询某个仓库支持的物流产品
     * 按照数据库配置 setting && 用户配置 user_panel 过滤
     * @param Request $request
     * @return array
     */
    public function warehouseShippingChannelList(Request $request): array
    {

        try {
            $warehouseCode = $request->json()->get('cwWarehouseCode');
            $userId = auth()->id();
            // 拿取仓库ID
            $warehouseId = Warehouse::where(['code' => $warehouseCode, 'active' => true])->first()->id;
            // 获取仓库绑定渠道
            $channelKeys = WarehouseBindChannel::getWarehouseBindChannelList($warehouseId);
            // 数据处理
            $channels = ShippingChannel::all($userId, $warehouseId)
                ->filter(fn (ShippingChannel $channel) => $channel->getAttribute('disabled') != 'true' && in_array($channel->getAttribute('key'), $channelKeys)) // 过滤掉不可用物流渠道
                ->mapToGroups(fn (ShippingChannel $channel) => [
                    // 按照仓库分组
                    $warehouseCode => [
                        'crossCountry' => false,       // 是否支持跨国配送
                        'cwWarehouseCode' => $warehouseCode,
                        'logisticsProductCode' => $channel->getAttribute('key'),
                        'logisticsProductName' => $channel->getAttribute('name'),
                    ]
                ])
                ->toArray();

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'logisticsProductMap' => $channels
                ],
                'serverTime' => time()
            ];
        } catch (\Exception $e) {
            TemuNotify::responseError(self::WAREHOUSE_SHIPPING_CHANNEL_LIST_ERROR['msg'] . ':' . $e->getMessage());
            return [
                'success' => false,
                'errorCode' => self::WAREHOUSE_SHIPPING_CHANNEL_LIST_ERROR['code'],
                'errorMsg' => self::WAREHOUSE_SHIPPING_CHANNEL_LIST_ERROR['msg'],
                'result' => [],
                'serverTime' => time()
            ];
        }
    }
}

<?php

namespace App\Http\Controllers\Api\Check;

use App\Helper;
use App\OutboundOrder;
use App\Services\Business\Charge\Cache\OutboundOrderPriceTableCacheService;
use Illuminate\Http\Request;

class BuildCachePriceTableController extends CheckController
{
    /**
     * 触发重新生成出库单价格表缓存webhook
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function buildOutboundOrderCachePriceTable(Request $request)
    {
        $outboundOrderId = $request->input('outbound_order_id', 0);
        if (!$outboundOrderId) {
            return response()->json(['message' => 'outbound_order_id required'], 400);
        }
        // 先检查缓存是否存在
        $cacheService = new OutboundOrderPriceTableCacheService();
        $cachedPriceTable = $cacheService->getCachedPriceTable($outboundOrderId);
        if ($cachedPriceTable) {
            $response = [
                'outbound_order_id' => $outboundOrderId,
                'price_table' => $cachedPriceTable, //直接返回缓存价格表数据
                'is_cache' => true,
            ];
        } else {
            /** @var OutboundOrder $order */
            $order = OutboundOrder::findOrFail($outboundOrderId);
            $response = [
                'outbound_order_id' => $order->id,
                'price_table' => $order->price_table, //触发重新生成价格表缓存
                'is_cache' => false,
            ];
        }

        return response()->json($response);
    }
}

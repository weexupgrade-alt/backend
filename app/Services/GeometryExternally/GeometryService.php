<?php

namespace App\Services\GeometryExternally;

use App\Commodity;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;

class GeometryService
{
    /**
     * @throws LogicException
     */
    public function uploadPost(array $params): bool
    {
        //根据type判断进入的业务
        $type = $params['type'];
        return match ($type) {
            'updateCommodities' => $this->updateCommodities($params),//处理几何设备处理产品测量数据更新
            'scanOutboundOrder' => $this->scanOutboundOrder($params),//处理几何设备处理出库订单
            default => throw new LogicException('type 无效'),
        };
    }

    /**
     * User: Yan
     * DateTime: 2024/11/6
     * @param array $params
     * @return bool
     * 处理几何设备处理产品测量数据更新
     * @throws LogicException
     */
    public function updateCommodities(array $params): bool
    {
        // 查询商品是否存在
        $commodityInfo = Commodity::query()->where('barCode', $params['barcode'])->first();
        if (!$commodityInfo) {
            throw new LogicException('商品不存在');
        }
        // 重量$params['weight'] 单位 kg 转换为 g
        $params['weight'] = $params['weight'] * 1000;
        /** @var Commodity $commodityInfo */
        $commodityInfo->updateSizeAndWeight($params['length'], $params['height'], $params['width'], $params['weight']);
        return true;
    }

    /**
     * @throws LogicException
     */
    public function scanOutboundOrder(array $params): bool
    {
        //根据tracking查询到订单id
        $orderInfo = OutboundOrder::decideTrashed()
            ->where('orderId', $params['query1'])
            ->orWhere('tracking_no', $params['query1'])
            ->orWhere('orderId', $params['query2'])
            ->orWhere('tracking_no', $params['query2']);
        if (strlen($params['query1']) >= 34 && strlen($params['query3']) >= 1) {
            $orderInfo->orWhere('orderId', $params['query3'])
                ->orWhere('tracking_no', $params['query3']);
        }
        $orderInfo = $orderInfo->first();
        $query1 = $params['query1'];
        $query2 = $params['query2'];
        $query3 = $params['query3'];

        if (is_null($orderInfo)) {
            // 查不到小包订单，查大宗订单, 大宗三方订单的 tracking_no 是在 box 里面的
            $deliveryBoxes = OutboundOrderDeliveryBox::query()
                ->where('created_at', '>', now()->startOfDay()->addMonths(-6))
                ->whereHas('order')
                ->where(function ($query) use ($query1, $query2, $query3) {
                    $query->orWhere('tracking_no', $query1)
                        ->orWhere('tracking_no', $query2);
                    if (strlen($query1) >= 34 && strlen($query3) >= 1) {
                        $query->orWhere('tracking_no', $query3);
                    }
                })
                ->first();
            $orderInfo = $deliveryBoxes->order;
        }

        if (is_null($orderInfo)) {
            throw new LogicException('未找到订单记录');
        }

        // 非待测量的状态不允许扫描
        if ($orderInfo->state != OutboundOrder::STATE_WAITING_FOR_MEASUREMENT) {
            throw new LogicException('订单状态异常');
        }

        /** @var OutboundOrder $orderInfo */
        return (bool)$orderInfo->callbackUpdate($orderInfo, $params);
    }
}

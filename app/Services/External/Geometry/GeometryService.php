<?php

namespace App\Services\External\Geometry;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Global\Validation\WarehouseAcl;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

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
            default => throw new LogicException(Helper::trans('geometry.upload-post.type-invalid')),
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
            throw new LogicException(Helper::trans('geometry.update-commodities.commodity-not-exist'));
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
        $orderInfo = OutboundOrder::query()->decideTrashed()
            ->where(function (Builder $query) use ($params) {
                $query->where('orderId', $params['query1'])
                ->orWhere('tracking_no', $params['query1'])
                ->orWhere('orderId', $params['query2'])
                ->orWhere('tracking_no', $params['query2']);

                if (strlen($params['query1']) >= 34 && strlen($params['query3']) >= 1) {
                    $query->orWhere('orderId', $params['query3'])
                        ->orWhere('tracking_no', $params['query3']);
                }
            });

        // 按tracking搜索时，限制半年内的订单
        // 匹配 query1 是否是 O812022505090002 格式的订单号
        if (!OutboundOrder::validOrderId($params['query1'])) {
            $orderInfo->where('created_at', '>=', Carbon::now()->subMonths(6));
        }

        $orderInfo = $orderInfo->first();

        if (is_null($orderInfo)) {
            throw new LogicException(Helper::trans('geometry.scan-outbound-order.order-not-found'));
        }

        // 检查订单所在仓库与当前登录仓库是否一致
        WarehouseAcl::validateOrderWarehouseOwnership($orderInfo->warehouse_id);

        // 非待测量的状态不允许扫描
        if ($orderInfo->state != OutboundOrder::STATE_WAITING_FOR_MEASUREMENT) {
            throw new LogicException(Helper::trans('geometry.scan-outbound-order.order-state-error'));
        }

        if ($orderInfo->isBulkOrder()) {
            $orderInfo = BulkOutboundOrder::query()->find($orderInfo->id);
        }

        /** @var OutboundOrder $orderInfo */
        return (bool)$orderInfo->callbackUpdate($orderInfo, $params);
    }
}

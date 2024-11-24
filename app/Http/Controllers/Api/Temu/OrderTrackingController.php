<?php

namespace App\Http\Controllers\Api\Temu;

use App\Http\Requests\Temu\OrderTrackingController\OrderTrackingRequest;
use App\Models\OutboundOrderLogistics;
use App\OutboundOrder;
use App\Services\Notify\TemuNotify;
use Illuminate\Http\Request;

class OrderTrackingController extends TemuController
{
    // 物流状枚举值
    public const STATUS_MAP = [
        9001  => 'Pre-shipment', // 预上网节点
        10013 => 'Manifest', // 尾程物流商的信息通知
        10012 => 'Manifest', // 尾程服务商生成的 call label 信息预报
        61900 => 'In transit by carrier', // 服务商交邮前的转运节点，例如交邮上网前的“卡转”等；是在尾程物流商官网无法查询到的节点内容
        62000 => 'Local Logistics provider ask for an extra charge', // 尾程物流商向消费者收费
        10014 => 'In transit', // 货物交邮后，到最后一公里派送点的一切非异常状态
        10015 => 'In transit - Exception', // 货物从清关完成后，到尾程派送点的一切异常状态
        10016 => 'Last Mile Carrier Picked up', // 尾程服务商首次揽收上网
        70500 => 'Arrived at Post Office', // 货物到达尾程派送点
        10017 => 'Out for Delivery', // 货物从尾程派送点，到客户签收前的一切非异常状态
        10018 => 'Delivery Exception', // 货物从尾程派送点，到客户签收前的一切非客户拒收的异常状态（不确定是否已尝试派送）
        70100 => 'Attempt Delivery', // 货物已经尝试送达客户，但不确定失败原因
        70200 => 'Delivery Failure', // 货物已经尝试送达客户，但客户拒绝、地址不详、电话联系不到等派送失败的状态
        70600 => 'Delivery appointment confirmed', // 货物到达派送阶段后，用户要求指定时间或者更改地址派送
        70300 => 'Delivery Failure-Carrier', // 由于服务商原因造成的派送失败，例如 damage
        70400 => 'Return to sender', // 包裹发生退件的场景
        70700 => 'The undelivered package is returned and Available for Pickup', // 未妥投的包裹发生退件并送到海外仓附近自提点，等待仓库提取
        10020 => 'Available for Pickup', // 货物送到自提点，等客户提取
        10021 => 'Delivered', // 签收状态
        10023 => 'Carrier accepted the claimed of Missing Parcel', // 包裹已经丢失，例如 lost、stolen
        90400 => 'The undelivered package is returned and delivered', // 未妥投的包裹发生退件并完成送达到海外仓，即“退件签收”
        10030 => 'Others', // 轨迹匹配不到任何节点的情况
        100100 => 'Invalid information' // 来自服务商、尾程物流商官方 API 的轨迹，官网没有展示，是我们不需要且不对消费者进行展示的轨
    ];


    /**
     * @desc 7.1 半托管合作对接仓轨迹查询接口
     * bg.certified.warehouse.order.tracking.get
     * @param OrderTrackingRequest $request
     * @return array
     */
    public function orderTracking(OrderTrackingRequest $request)
    {
        $preData = $this->preData($request);
        // 可能是大宗 也可能是小包 但是大宗是三方上传先统一只处理小包
        try {
            $order = OutboundOrder::where('tracking_no', $preData['trackingNo'])
                ->where('user_id', $preData['userId'])
                ->first();

            if (!$order) {
                return [
                    'success' => false,
                    'errorCode' => 404,
                    'errorMsg' => 'Tracking number does not exist',
                    'result' => []
                ];
            }

            $warehouse = $order->warehouse;
            $origin = $warehouse->country . ',' . $warehouse->state . ',' . $warehouse->city;
            $address = $order->shipTo;                                                          /**@phpstan-ignore-line*/
            $destination = $address->country . ',' . $address->state . ',' . $address->city;
            $company = config('temu.carrier_map')[$order->shipping_channel_key];
            $tracking = $order->tracking_no;
            $traceEventList = OutboundOrderLogistics::getFullOrderLogisticsForTemuByOrderId($order->id);

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'orderNo' => $order->id,                                    // 订单号
                    'trackingNo' => $tracking,                                  // 追踪号
                    'origin' => $origin,                                        // 起始地,细化到三级地址(市),每级地址逗号分割
                    'destination' => $destination,                              // 目的地,细化到三级地址(市),每级地址逗号分割
                    'carrierName' => $company,                                  // 承运商
                    'status' => $traceEventList[0]['eventStatus'],              // 物流状态
                    'traceEventList' => $traceEventList
                ]
            ];
        } catch (\Exception $e) {
            // 飞书通知
            TemuNotify::responseError(self::ORDER_CREATE_ERROR['msg'] . ':' . $e->getMessage(), $e);
            return [
                'success' => false,
                'errorCode' => self::ORDER_TRACKING_ERROR['code'],
                'errorMsg' => self::ORDER_TRACKING_ERROR['msg'],
                'result' => []
            ];
        }
    }

    /**
     * 预处理数据
     *
     * @param Request $request
     * @return array
     */
    private function preData(Request $request): array
    {
        $trackingNo = $request->json('trackingNo');
        $userId = auth()->id();

        return compact(
            'trackingNo',
            'userId'
        );
    }
}

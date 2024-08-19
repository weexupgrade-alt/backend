<?php

namespace App\Http\Controllers\Api\Temu;

use App\Models\OrderLogistics;
use App\OutboundOrder;
use App\Services\Logistics\LogisticsService;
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

    public function orderTracking(Request $request)
    {
        $preData = $this->preData($request);
        // 可能是大宗 也可能是小包 但是大宗是三方上传先统一只处理小包
        try {
            $order = OutboundOrder::where('tracking_no', $preData['trackingNo'])
                ->where('user_id', $preData['userId'])
                ->where('tracking_no', $preData['trackingNo'])
                ->first();

            if (!$order) {
                return [
                    'success' => false,
                    'errorCode' => 404,
                    'errorMsg' => '追踪号不存在',
                    'result' => []
                ];
            }
            $company = $order->shipping_channel_key;
            $warehouseId = $order->warehouse_id;
            $tracking = $order->tracking_no;
            // TODO 下面这两个方法需要确认
            $trackingInfo = LogisticsService::getTrackingStatusV2($company, $warehouseId, $tracking);
            $traceEventList = OrderLogistics::getLatestStatusByOrderIds([$order->id]);

            return [
                'success' => true,
                'errorCode' => 0,
                'errorMsg' => '',
                'result' => [
                    'orderNo' => $order->id,                                    // 订单号
                    'trackingNo' => $tracking,                                  // 追踪号
                    'origin' => '',                                             // 起始地,细化到三级地址(市),每级地址逗号分割  TODO 确认
                    'destination' => '',                                        // 目的地,细化到三级地址(市),每级地址逗号分割  TODO 确认
                    'carrierName' => $company,                                  // 承运商
                    'status' => $trackingInfo['status'],                        // 物流状态
                    'traceEventList' => [                                       // TODO 替换为真实数据
                        [
                            'timeZone' => 'GMT+08:00',
                            // 事件发生时区，需为当地准确时区，且要考虑冬令时/夏令时的切换，比如美国冬令时时区有美国本土（-5、-6、-7、-8），阿拉斯加（-9），夏威夷（-10），当变为夏令时时，时区要+1 字段格式：“GMT+08:00”、“GMT-06:00”
                            'eventTime' => 1627584000,
                            // 事件发生时间
                            'eventDescription' => '已揽收',
                            // 轨迹描述
                            'eventStatus' => 'IN_TRANSIT',
                            // 轨迹状态,枚举
                            'location' => '广州市',
                            // 事件发生地点
//                            'eventCountry' => '中国',               // 事件发生国家
//                            'eventProvince' => 'GD',                // 事件发生省份/州二字码缩写
//                            'eventCity' => 'GUANGZHOU',             // 事件发生城市, 需为英文，所有字母大写
//                            'eventZipCode' => '510000',             // 事件发生地邮编
                            'lastEvent' => 'N'
                            // 最后轨迹(Y/N),Y 表示当前订单后续不再有轨迹更新
                        ],
                    ]
                ]
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'errorCode' => 500,
                'errorMsg' => '查询失败',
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
        $cwProviderCode = $request->json('cwProviderCode');
        $cwProviderName = $request->json('cwProviderName');
        $cwCustomCode = $request->json('cwCustomCode');
        $cwAccessToken = $request->json('cwAccessToken');
        $platform = $request->json('platform');
        $trackingNo = $request->json('trackingNo');
        $userId = auth()->id ?? 80000;

        return compact(
            'cwProviderCode',
            'cwProviderName',
            'cwCustomCode',
            'cwAccessToken',
            'platform',
            'trackingNo',
            'userId'
        );
    }
}

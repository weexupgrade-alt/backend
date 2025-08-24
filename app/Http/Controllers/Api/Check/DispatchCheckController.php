<?php

namespace App\Http\Controllers\Api\Check;

use App\Helper;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use Illuminate\Http\Request;

class DispatchCheckController extends CheckController
{
    /**
     * dispatch请求主服务检查订单是否存在
     *
     * @param  Request  $request
     *
     * @return array
     */
    public function orderExits(Request $request)
    {
        // 因为没有走dispatch，所以这里需要手动记录请求日志
        Helper::writeLog('dispatch_check_order_logs', [
            'action'  => 'request-start',
            'time'    => date('Y-m-d H:i:s'),
            'request' => $request->all()
        ]);
        $data = $request->all();
        $temuOrders = $data['temu'] ?? [];
        $v3Orders = $data['v3'] ?? [];

        // 查询temu相关订单
        $batchOrderNos = array_keys($temuOrders);
        $temuQueryBulkBatchOrderList = TemuQueryCustomerLabelBatchOrderList::withTrashed()
            ->whereIn('batch_order_no', $batchOrderNos)
            ->with('bulkOutboundOrder')
            ->get();
        $temuQueryBatchOrderList = TemuQueryBatchOrderList::withTrashed()
            ->whereIn('batch_order_no', $batchOrderNos)
            ->with('outboundOrder')
            ->get();

        $allTemuOrders = $temuQueryBatchOrderList->merge($temuQueryBulkBatchOrderList)->keyBy('batch_order_no');
        // 处理检查数据
        $temuCheck = collect($temuOrders)->map(fn($order) => [
            'requestId'    => $order['requestId'],
            'batchOrderNo' => $order['batchOrderNo'],
            'checkSuccess' => $allTemuOrders->has($order['batchOrderNo']) ? 'success' : 'fail'
        ]);
        // v3订单检查
        $outboundOrderOrderIds = array_keys($v3Orders);
        $allV3Orders = OutboundOrder::withTrashed()
            ->whereIn('orderId', $outboundOrderOrderIds)
            ->get()
            ->keyBy('orderId');
        $v3Check = collect($v3Orders)->map(fn($order) => [
            'requestId'    => $order['requestId'],
            'orderId'      => $order['orderId'],
            'checkSuccess' => $allV3Orders->has($order['orderId']) ? 'success' : 'fail'
        ]);
        $response = [
            'temu' => $temuCheck->toArray(),
            'v3'   => $v3Check->toArray()
        ];
        // 记录日志
        Helper::writeLog('dispatch_check_order_logs', [
            'action'   => 'request-end',
            'time'     => date('Y-m-d H:i:s'),
            'response' => $response
        ]);

        return $response;
    }
}

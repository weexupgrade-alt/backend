<?php

namespace App\Jobs\Temu;

use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;
use App\Services\Notify\TemuNotify;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class OrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    private TemuQueryBatchOrderList $orderList;

    /**
     * @desc 小包出库订单状态确认及错误信息推送
     * @param TemuQueryBatchOrderList $orderList
     * @return void
     * 4.4 合作仓订单状态变更接口
     * bg.certified.warehouse.order.status.change
     */
    public function __construct(TemuQueryBatchOrderList $orderList)
    {
        $this->orderList = $orderList;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        /** @var TemuQueryBatchOrderList $temuOrderList */
        $temuOrderList = $this->orderList;
        /** @var OutboundOrder $outboundOrder */
        $outboundOrder = $this->orderList->outboundOrder;

        if (!$outboundOrder) {
            return;
        }
        try {
            DB::transaction(function () use ($outboundOrder) {
                $outboundOrder->runEvent("confirm");
            });
        } catch (\Throwable $th) {
            // 小包出库单确认失败
            $errorMessage = $th->getMessage();
            $businessData = [
                'batchOrderNo' => $temuOrderList->batch_order_no,
                'cwProviderCode' => config('temu.cw_provider_code'),
                'cwProviderName' => config('temu.cw_provider_name'),
                'orderSnList' => $temuOrderList->split_order_list,
                'orderStatus' => 99,
                'failCode' => '',
                'failReason' => $errorMessage,
            ];
            TemuNotify::pushError(json_encode($businessData));
            $this->saveErrorLog($businessData);

            $uri = config('temu.common_uri.order-status-change');
            $request = TemuTools::addRequestCommonParams($businessData, $uri);

            $this->sendRequest($uri, $request, [
                'user_id' => $outboundOrder->user_id,
                'temu_query_batch_orders_id' => $temuOrderList->id,
                'temu_query_order_lists_id' => $temuOrderList->id,
                'outbound_orders_id' => $outboundOrder->id,
                'error_msg' => $errorMessage,
            ], 'order_status_change_push');
        }
    }
}

<?php

namespace App\Jobs\SfExpress;

use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Business\Notify\SfNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SfInboundOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;


    private SfInboundOrder $sfInboundOrder;
    private ?array $batchUuidAndUsers;

    /**
     * 3.14 入库单下发接口 确认顺丰入库单单
     *
     * @param  SfInboundOrder  $sfInboundOrder
     * @param  array|null      $batchUuidAndUsers
     */
    public function __construct(SfInboundOrder $sfInboundOrder, array|null $batchUuidAndUsers = null)
    {
        $this->sfInboundOrder = $sfInboundOrder;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }


    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (SfInboundOrder::onlyTrashed()->find($this->sfInboundOrder->id)) {
            return;
        }

        $inboundOrder = $this->sfInboundOrder->inboundOrder;

        try {
            DB::transaction(function () use ($inboundOrder) {
                $inboundOrder->runEvent('confirm_shipping');
            });
        } catch (Throwable $th) {
            $businessData = [
                'TransactionId' => SfTools::makeUniqueTransactionId(),
                'CompanyCode'   => $this->sfInboundOrder->company_code,
                'WarehouseCode' => $this->sfInboundOrder->warehouse_code,
                'ErpOrder'      => $this->sfInboundOrder->erp_order,
                'ShipmentId'    => $this->sfInboundOrder->receipt_id,
                'ProcessTime'   => now()->toDateTimeString(),
                'DataStatus'    => 99
            ];
            $pushType = 'inbound-order-confirm-fail'; // 异步确认入库单失败
            // 飞书告警
            SfNotify::sfConfirmWarn(json_encode($businessData, JSON_UNESCAPED_UNICODE), $th, $pushType);
            // 标记异常原因 && 至美通订单回滚草稿 && SF 回滚草稿
            $this->sfInboundOrder->abnormal_reason = SfInboundOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            $this->sfInboundOrder->save();
        }
    }
}

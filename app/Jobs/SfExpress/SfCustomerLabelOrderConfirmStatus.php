<?php

namespace App\Jobs\SfExpress;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class SfCustomerLabelOrderConfirmStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use SfHttp;
    use SfLogService;


    private SfCustomerLabelOrder $sfOrder;

    public function __construct(SfCustomerLabelOrder $sfOrder)
    {
        $this->sfOrder = $sfOrder;
    }


    /**
     * Execute the job.
     *
     * @return void
     * @throws LogicException
     */
    public function handle(): void
    {
        // 加一个判定, 如果在确认之前这个单被取消了, 那么就不需要再确认了
        if (SfCustomerLabelOrder::onlyTrashed()->find($this->sfOrder->id)) {
            return;
        }

        /** @var OutboundOrder $bulkOutboundOrder */
        $bulkOutboundOrder = $this->sfOrder->outboundOrder;

        try {
            DB::transaction(function () use ($bulkOutboundOrder) {
                // 检查库存是否足够
                $orderItems = $bulkOutboundOrder->items()->get();
                $commodityNeeds = $orderItems->groupBy('commodity_id')->map(function ($items) {
                    return $items->sum('count');
                });
                $inSufficientCommodities = [];
                foreach ($commodityNeeds as $commodityId => $needCount) {
                    $commodity = Commodity::find($commodityId);
                    list($availableCount, $total, $lockCount) = $commodity->getAvailableCount($bulkOutboundOrder->warehouse_id);
                    if ($needCount > $availableCount) {
                        $inSufficientCommodities[] = "缺货信息: 缺货商品sku：$commodity->SKU, 订单需要商品数：$needCount, 实际可用库存数：$availableCount";
                    }
                }
                if (!empty($inSufficientCommodities)) {
                    throw new LogicException(Helper::trans("exceptions.common.message", ['message' => implode(';', $inSufficientCommodities)]));
                }
                $bulkOutboundOrder->runEvent('confirming');
            });
        } catch (Throwable $th) {
            // 删除sf订单 && 标记删除原因 && 删除至美通订单
            $this->sfOrder->delete_reason = SfCustomerLabelOrder::DELETE_REASON_SYSTEM_CONFIRM_FAIL;
            $this->sfOrder->save();
            $this->sfOrder->runEvent('cancel');
            // TODO 添加飞书告警 && 看下后续怎么告知顺丰这单失败了
        }
    }
}

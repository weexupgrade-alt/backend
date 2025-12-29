<?php

namespace App\Console\Commands\Sys\Label;

use App\Helper;
use App\Jobs\Label\ValidateLabelConsistencyJob;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\ReturnOrder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class ValidateOutboundOrdersLabelConsistency extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'label:validate-outbound-orders-label-consistency';

    /**
     * The console command description.
     * 验证出库单 label 一致性
     * @var string
     */
    protected $description = 'validate outbound orders label consistency';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        // 排除的状态
        $excludeStates = [
            OutboundOrder::STATE_DRAFT,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_FINISHED
        ];

        // 一个月内的订单
        $createdAtBetween = [
            Carbon::now()->subMonths(1)->startOfDay(),
            Carbon::now()->endOfDay()
        ];

        // 1. 一件代发、三方直连、三方上传
        $this->infoAndLog('start outboundorder, bill to third and cusotmer label order:');

        OutboundOrder::query()
            ->whereIn('order_type', [
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
            ])
            ->whereNotIn('state', $excludeStates)
            ->where(function (Builder $query) {
                $query->whereNotNull('label_md5')
                    ->orWhereNotNull('label_watermark_md5');
            })
            ->whereNotNull('label_image_url')
            ->whereBetween('created_at', $createdAtBetween)
            ->chunkById(500, function ($outboundOrders) {
                foreach ($outboundOrders as $outboundOrder) {
                    // 分发任务到队列
                    $this->infoAndLog('dispatch outboundorder, bill to third and cusotmer label order id: ' . $outboundOrder->orderId);
                    ValidateLabelConsistencyJob::dispatch($outboundOrder)->onQueue('validate_label_consistency');
                }
            });

        $this->infoAndLog('end outboundorder, bill to third and cusotmer label order dispatch');


        // 2. 批量中转出库单
        $this->infoAndLog('start transfer outboundorder:');

        OutboundOrderDeliveryBox::query()
            ->whereNotNull('label_md5')
            ->whereNotNull('label_image_url')
            ->whereBetween('created_at', $createdAtBetween)
            ->whereHas('order', function (Builder $query) use ($excludeStates) {
                $query->whereNotIn('state', $excludeStates);
            })
            ->chunkById(500, function ($outboundOrderDeliveryBoxs) {
                foreach ($outboundOrderDeliveryBoxs as $outboundOrderDeliveryBox) {
                    // 分发任务到队列
                    $this->infoAndLog('dispatch transfer outboundorder id: ' . $outboundOrderDeliveryBox->order->orderId . ' box id: ' . $outboundOrderDeliveryBox->id);
                    ValidateLabelConsistencyJob::dispatch($outboundOrderDeliveryBox)->onQueue('validate_label_consistency');
                }
            });

        $this->infoAndLog('end transfer outboundorder dispatch');

        // 3. 退件单
        $this->infoAndLog('start returnOrder:');

        ReturnOrder::query()
            ->whereNotIn('state', [
                ReturnOrder::STATE_DRAFT,
                ReturnOrder::STATE_FINISHED
            ])
            ->whereNotNull('label_md5')
            ->whereNotNull('label_image_url')
            ->whereBetween('created_at', $createdAtBetween)
            ->chunkById(500, function ($returnOrders) {
                foreach ($returnOrders as $returnOrder) {
                    // 分发任务到队列
                    $this->infoAndLog('dispatch returnOrder id: ' . $returnOrder->orderId);
                    ValidateLabelConsistencyJob::dispatch($returnOrder)->onQueue('validate_label_consistency');
                }
            });

        $this->infoAndLog('end returnOrder dispatch');
    }


    private function infoAndLog($message, $level = 'info')
    {
        if ('error' == $level) {
            $this->error($message);
        } else {
            $this->info($message);
        }
        Helper::writeLog('validate-outbound-orders-label-consistency', $message);
    }
}

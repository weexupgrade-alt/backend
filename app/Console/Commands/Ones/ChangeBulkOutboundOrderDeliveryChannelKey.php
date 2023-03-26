<?php

namespace App\Console\Commands\Ones;

use App\BulkOutboundOrderDelivery;
use Illuminate\Console\Command;
use App\Helper;

class ChangeBulkOutboundOrderDeliveryChannelKey extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:change-bulk-outbound-order-delivery-channel-key';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新大宗出库单发货单渠道 key';

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        ini_set('memory_limit', '4G');

        try {
            // 处理大宗订单发货单
            $this->info('处理大宗订单发货单');
            Helper::WriteLog('change_shipping_channel_key_to_new', '处理大宗订单发货单');
            self::updateBulkOutboundOrderDelivery('fedex', 'FedEx_GRD');
            self::updateBulkOutboundOrderDelivery('ups', 'UPS_GRD');
            $this->info('大宗订单发货单处理完成');
            Helper::WriteLog('change_shipping_channel_key_to_new', '大宗订单发货单处理完成');

        } catch (\Throwable $th) {
            Helper::WriteLog('change_shipping_channel_key_to_new', '更新失败-'.$th->getMessage());
            throw $th;
        }
    }

    public function updateBulkOutboundOrderDelivery($old, $new)
    {
        Helper::WriteLog('change_shipping_channel_key_to_new', '大宗订单发货单-从 '.$old.' 更新为 '.$new);
        $this->info('从 '.$old.' 更新为 '.$new);

        BulkOutboundOrderDelivery::query()
            ->where('shipping_channel_key', $old)
            ->orderByDesc('id')
            ->chunk(500, function ($items) use ($new)
            {
                foreach ($items as $item) {
                    $item->update([
                        'shipping_channel_key' => $new
                    ]);
                }
            });
    }
}
